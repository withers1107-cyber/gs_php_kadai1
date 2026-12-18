<?php
// セッションは旧データの引き継ぎに使い、以降の履歴やプレイリストはJSONファイルへ保存します。
session_start();
header('Content-Type: application/json; charset=utf-8');

// ブラウザごとにデータを分けるため、ランダムなIDをCookieで保持し、保存時にはハッシュ化します。
$historyCookie = 'music_history_id';
$historyId = $_COOKIE[$historyCookie] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $historyId)) {
    $historyId = bin2hex(random_bytes(16));
    $cookiePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/';
    setcookie($historyCookie, $historyId, [
        'expires' => time() + 31536000,
        'path' => $cookiePath,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}
$historyKey = hash('sha256', $historyId);
$oldStorageRoot = rtrim(ini_get('upload_tmp_dir') ?: sys_get_temp_dir(), DIRECTORY_SEPARATOR);
$oldStorageDirectory = $oldStorageRoot . DIRECTORY_SEPARATOR . 'my-play-list';
$storageDirectory = __DIR__ . '/data';
if (!is_dir($storageDirectory)) @mkdir($storageDirectory, 0770, true);
if (!is_dir($storageDirectory) || !is_writable($storageDirectory)) {
    http_response_code(500);
    echo json_encode(['error' => '保存先フォルダに書き込めません。XAMPPのtempフォルダの権限を確認してください。'], JSON_UNESCAPED_UNICODE);
    exit;
}
$historyFile = $storageDirectory . '/play_history.json';
$playlistFile = $storageDirectory . '/playlists.json';

// 前バージョンの一時フォルダにある、特定ブラウザのデータを読み込みます。
function readLegacyUserData($file, $key) {
    $allData = json_decode(@file_get_contents($file), true) ?: [];
    return $allData[$key] ?? [];
}

// JSONファイルをロックして読み書きし、同時アクセスによるデータ破損を防ぎます。
function updateHistoryFile($file, $key, $update, $fallback = []) {
    $handle = fopen($file, 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        if ($handle) fclose($handle);
        return null;
    }
    $contents = stream_get_contents($handle);
    $allHistory = json_decode($contents ?: '', true) ?: [];
    $currentData = array_key_exists($key, $allHistory) ? $allHistory[$key] : $fallback;
    $history = $update($currentData);
    $allHistory[$key] = $history;
    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, json_encode($allHistory, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    return $history;
}

// プレイリスト全体をJSONファイルへ保存します。
function savePlaylists($file, $key, $playlists) {
    return updateHistoryFile($file, $key, static fn($current) => $playlists);
}

// 作成内容をテキスト形式の記録ファイルへ追記します。
function appendPlaylistRecord($file, $record) {
    $handle = fopen($file, 'ab');
    if (!$handle || !flock($handle, LOCK_EX)) {
        if ($handle) fclose($handle);
        return false;
    }
    $written = fwrite($handle, $record);
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    return $written !== false;
}

// 旧セッションや一時フォルダのプレイリストを、新しい保存先へ引き継ぎます。
$legacyPlaylists = $_SESSION['playlists'] ?? [];
if (!$legacyPlaylists) $legacyPlaylists = readLegacyUserData($oldStorageDirectory . '/playlists.json', $historyKey);
$storedPlaylists = updateHistoryFile($playlistFile, $historyKey, static function ($saved) use ($legacyPlaylists) {
    return $saved;
}, $legacyPlaylists);
if ($storedPlaylists === null) {
    http_response_code(500);
    echo json_encode(['error' => 'プレイリストファイルにアクセスできません'], JSON_UNESCAPED_UNICODE);
    exit;
}
$playlists = $storedPlaylists;

// ブラウザから履歴を求められたら、履歴とプレイリストをJSONで返します。
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'history') {
    $legacyHistory = $_SESSION['play_history'] ?? [];
    if (!$legacyHistory) $legacyHistory = readLegacyUserData($oldStorageDirectory . '/play_history.json', $historyKey);
    $history = updateHistoryFile($historyFile, $historyKey, static function ($entries) {
        foreach ($entries as &$entry) $entry['entryId'] ??= bin2hex(random_bytes(8));
        unset($entry);
        return $entries;
    }, $legacyHistory);
    unset($_SESSION['play_history']);
    if ($history === null) { http_response_code(500); echo json_encode(['error' => '再生履歴ファイルに保存できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
    echo json_encode(['history' => $history, 'playlists' => $playlists], JSON_UNESCAPED_UNICODE);
    exit;
}

// 以降の更新処理はJSON形式のPOSTリクエストだけ受け付けます。
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POSTリクエストで検索してください'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$playFile = $storageDirectory . '/track_play_counts.json';
$playCounts = json_decode(@file_get_contents($playFile), true) ?: [];
// 再生履歴の全消去と、指定された1件だけの削除を処理します。
if (($input['action'] ?? '') === 'clearHistory') {
    $history = updateHistoryFile($historyFile, $historyKey, static fn($entries) => []);
    if ($history === null) { http_response_code(500); echo json_encode(['error' => '再生履歴を更新できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
    echo json_encode(['history' => $history], JSON_UNESCAPED_UNICODE);
    exit;
}
if (($input['action'] ?? '') === 'deleteHistoryItem') {
    $entryId = (string)($input['entryId'] ?? '');
    $history = updateHistoryFile($historyFile, $historyKey, static fn($entries) => array_values(array_filter($entries, static fn($entry) => ($entry['entryId'] ?? '') !== $entryId)));
    if ($history === null) { http_response_code(500); echo json_encode(['error' => '再生履歴を更新できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
    echo json_encode(['history' => $history, 'playlists' => $playlists], JSON_UNESCAPED_UNICODE);
    exit;
}
// プレイリスト作成フォームの内容を検証し、任意の再生履歴曲と一緒に保存します。
if (($input['action'] ?? '') === 'createPlaylist') {
    $name = trim($input['name'] ?? '');
    $memo = trim($input['memo'] ?? '');
    $playedEntryId = trim($input['playedEntryId'] ?? '');
    if ($name === '' || (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) > 50) {
        http_response_code(400);
        echo json_encode(['error' => 'プレイリスト名は1〜50文字で入力してください'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (function_exists('mb_substr')) {
        $name = mb_substr($name, 0, 50, 'UTF-8');
        $memo = mb_substr($memo, 0, 1000, 'UTF-8');
    } else {
        $name = substr($name, 0, 150);
        $memo = substr($memo, 0, 3000);
    }
    $playedTrack = null;
    if ($playedEntryId !== '') {
        $history = readLegacyUserData($historyFile, $historyKey);
        foreach ($history as $entry) {
            if (($entry['entryId'] ?? '') === $playedEntryId) { $playedTrack = $entry; break; }
        }
        if ($playedTrack === null) {
            http_response_code(400);
            echo json_encode(['error' => '選んだ再生データが履歴に見つかりません'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    $playlist = ['id' => bin2hex(random_bytes(8)), 'name' => $name, 'memo' => $memo, 'tracks' => []];
    if ($playedTrack !== null) {
        $playlist['tracks'][] = [
            'id' => (string)($playedTrack['id'] ?? ''),
            'title' => $playedTrack['title'] ?? '不明な曲',
            'artist' => $playedTrack['artist'] ?? '不明なアーティスト',
            'genre' => $playedTrack['genre'] ?? '',
            'artwork' => $playedTrack['artwork'] ?? '',
            'preview' => $playedTrack['preview'] ?? ''
        ];
    }
    $playlists[] = $playlist;
    $saved = savePlaylists($playlistFile, $historyKey, $playlists);
    if ($saved === null) { http_response_code(500); echo json_encode(['error' => 'プレイリストを保存できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
    $cleanText = static fn($value) => str_replace(["\r", "\n"], ' ', $value);
    $recordLines = [
        '=== プレイリスト作成記録 ===',
        '作成日時: ' . date(DATE_ATOM),
        'プレイリスト名: ' . $cleanText($name),
        'メモ: ' . ($memo !== '' ? $cleanText($memo) : '（なし）'),
        '再生データ: ' . ($playedTrack !== null ? $cleanText(($playedTrack['title'] ?? '') . ' / ' . ($playedTrack['artist'] ?? '') . ' / ' . ($playedTrack['playedAt'] ?? '')) : '（選択なし）'),
        ''
    ];
    // 作成日時・名前・メモ・選んだ再生データを、1件分のテキスト記録にまとめます。
    if (!appendPlaylistRecord($storageDirectory . '/playlist_records.txt', implode(PHP_EOL, $recordLines) . PHP_EOL)) {
        http_response_code(500);
        echo json_encode(['error' => 'プレイリストは作成されましたが、txt記録を保存できませんでした'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['playlists' => $saved], JSON_UNESCAPED_UNICODE);
    exit;
}
// プレイリスト削除、曲の登録、曲の削除や並べ替えを処理します。
if (($input['action'] ?? '') === 'deletePlaylist') {
    $playlistId = (string)($input['playlistId'] ?? '');
    $previousCount = count($playlists);
    $playlists = array_values(array_filter($playlists, static fn($playlist) => $playlist['id'] !== $playlistId));
    if (count($playlists) === $previousCount) {
        http_response_code(404);
        echo json_encode(['error' => 'プレイリストが見つかりません'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $saved = savePlaylists($playlistFile, $historyKey, $playlists);
    if ($saved === null) { http_response_code(500); echo json_encode(['error' => 'プレイリストを削除できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
    echo json_encode(['playlists' => $saved], JSON_UNESCAPED_UNICODE);
    exit;
}
if (($input['action'] ?? '') === 'addToPlaylist') {
    $playlistId = (string)($input['playlistId'] ?? '');
    $trackId = (string)($input['trackId'] ?? '');
    if (!ctype_digit($trackId)) {
        http_response_code(400);
        echo json_encode(['error' => '曲を識別できませんでした'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    foreach ($playlists as &$playlist) {
        if ($playlist['id'] !== $playlistId) continue;
        $exists = false;
        foreach ($playlist['tracks'] as $savedTrack) {
            if ($savedTrack['id'] === $trackId) { $exists = true; break; }
        }
        if (!$exists) {
            $playlist['tracks'][] = [
                'id' => $trackId,
                'title' => mb_substr(trim($input['title'] ?? '不明な曲'), 0, 200),
                'artist' => mb_substr(trim($input['artist'] ?? '不明なアーティスト'), 0, 200),
                'genre' => mb_substr(trim($input['genre'] ?? ''), 0, 100),
                'artwork' => filter_var($input['artwork'] ?? '', FILTER_VALIDATE_URL) ?: '',
                'preview' => filter_var($input['preview'] ?? '', FILTER_VALIDATE_URL) ?: ''
            ];
        }
        unset($playlist);
        $saved = savePlaylists($playlistFile, $historyKey, $playlists);
        if ($saved === null) { http_response_code(500); echo json_encode(['error' => 'プレイリストを保存できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
        echo json_encode(['playlists' => $saved], JSON_UNESCAPED_UNICODE);
        exit;
    }
    unset($playlist);
    http_response_code(404);
    echo json_encode(['error' => 'プレイリストが見つかりません'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (in_array($input['action'] ?? '', ['removePlaylistTrack', 'movePlaylistTrack'], true)) {
    $playlistId = (string)($input['playlistId'] ?? '');
    $trackId = (string)($input['trackId'] ?? '');
    foreach ($playlists as &$playlist) {
        if ($playlist['id'] !== $playlistId) continue;
        $trackIndex = null;
        foreach ($playlist['tracks'] as $index => $track) {
            if ($track['id'] === $trackId) { $trackIndex = $index; break; }
        }
        if ($trackIndex === null) break;
        if (($input['action'] ?? '') === 'removePlaylistTrack') {
            array_splice($playlist['tracks'], $trackIndex, 1);
        } else {
            $direction = $input['direction'] ?? '';
            $targetIndex = $trackIndex + ($direction === 'up' ? -1 : ($direction === 'down' ? 1 : 0));
            if ($targetIndex >= 0 && $targetIndex < count($playlist['tracks'])) {
                [$playlist['tracks'][$trackIndex], $playlist['tracks'][$targetIndex]] = [$playlist['tracks'][$targetIndex], $playlist['tracks'][$trackIndex]];
            }
        }
        unset($playlist);
        $saved = savePlaylists($playlistFile, $historyKey, $playlists);
        if ($saved === null) { http_response_code(500); echo json_encode(['error' => 'プレイリストを保存できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
        echo json_encode(['playlists' => $saved], JSON_UNESCAPED_UNICODE);
        exit;
    }
    unset($playlist);
    http_response_code(404);
    echo json_encode(['error' => 'プレイリストまたは曲が見つかりません'], JSON_UNESCAPED_UNICODE);
    exit;
}
// 曲の再生回数を数え、ブラウザ別の履歴ファイルにも再生情報を追加します。
if (($input['action'] ?? '') === 'trackPlay') {
    $trackId = (string)($input['trackId'] ?? '');
    if (!ctype_digit($trackId)) {
        http_response_code(400);
        echo json_encode(['error' => '曲を識別できませんでした'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $playCounts[$trackId] = ($playCounts[$trackId] ?? 0) + 1;
    file_put_contents($playFile, json_encode($playCounts), LOCK_EX);
    $historyTrack = [
        'entryId' => bin2hex(random_bytes(8)),
        'id' => $trackId,
        'title' => mb_substr(trim($input['title'] ?? '不明な曲'), 0, 200),
        'artist' => mb_substr(trim($input['artist'] ?? '不明なアーティスト'), 0, 200),
        'genre' => mb_substr(trim($input['genre'] ?? ''), 0, 100),
        'artwork' => filter_var($input['artwork'] ?? '', FILTER_VALIDATE_URL) ?: '',
        'preview' => filter_var($input['preview'] ?? '', FILTER_VALIDATE_URL) ?: '',
        'playedAt' => date(DATE_ATOM)
    ];
    $legacyHistory = $_SESSION['play_history'] ?? [];
    if (!$legacyHistory) $legacyHistory = readLegacyUserData($oldStorageDirectory . '/play_history.json', $historyKey);
    $history = updateHistoryFile($historyFile, $historyKey, static function ($entries) use ($historyTrack) {
        foreach ($entries as &$entry) $entry['entryId'] ??= bin2hex(random_bytes(8));
        unset($entry);
        array_unshift($entries, $historyTrack);
        return array_slice($entries, 0, 50);
    }, $legacyHistory);
    unset($_SESSION['play_history']);
    if ($history === null) { http_response_code(500); echo json_encode(['error' => '再生履歴を保存できませんでした'], JSON_UNESCAPED_UNICODE); exit; }
    echo json_encode(['playCount' => $playCounts[$trackId], 'history' => $history], JSON_UNESCAPED_UNICODE);
    exit;
}
// 検索条件を検証して、音楽検索APIへ送ります。
if (($input['action'] ?? '') !== 'genreSearch') {
    http_response_code(400);
    echo json_encode(['error' => '検索内容を確認してください'], JSON_UNESCAPED_UNICODE);
    exit;
}

$allowedGenres = ['j-pop', 'pop', 'rock', 'hip-hop', 'r&b', 'electronic', 'jazz', 'classical', 'anime', 'country', 'reggae', 'folk'];
$genre = strtolower(trim($input['genre'] ?? ''));
$moodOptions = ['happy uplifting' => '楽しい・明るい', 'calm relaxing' => '落ち着きたい', 'sad emotional' => '悲しい・しんみり', 'energetic' => '元気を出したい', 'romantic love' => 'ロマンチック', 'nostalgic' => '懐かしい気分', 'dreamy' => '夢見心地'];
$situationOptions = ['workout exercise' => '運動・トレーニング', 'study focus' => '勉強・集中', 'sleep' => '寝る前', 'commute' => '通学・通勤', 'driving road trip' => 'ドライブ', 'party dance' => 'パーティー', 'rainy day' => '雨の日', 'morning' => '朝の時間'];
$mood = trim($input['mood'] ?? '');
$situation = trim($input['situation'] ?? '');
$query = trim($input['query'] ?? '');
if (!in_array($genre, $allowedGenres, true) || ($mood !== '' && !isset($moodOptions[$mood])) || ($situation !== '' && !isset($situationOptions[$situation]))) {
    http_response_code(400);
    echo json_encode(['error' => 'ジャンルを選び直してください'], JSON_UNESCAPED_UNICODE);
    exit;
}

// キーワードを先頭に置き、ジャンルや気分より曲名・アーティスト名を優先して検索。
$searchTerms = array_filter([$query, $genre, $mood, $situation]);
$term = urlencode(trim(implode(' ', $searchTerms)));
$url = 'https://itunes.apple.com/search?term=' . $term . '&country=JP&media=music&entity=song&limit=50';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_USERAGENT => 'Mozilla/5.0'
]);
$response = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$searchData = json_decode($response ?: '', true);
if ($status !== 200 || !isset($searchData['results'])) {
    http_response_code(502);
    echo json_encode(['error' => '音楽検索サービスに接続できませんでした'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 検索したジャンル、気分、シチュエーションごとの回数を集計します。
$genreFile = $storageDirectory . '/genre_search_counts.json';
$genreTotals = json_decode(@file_get_contents($genreFile), true) ?: [];
$genreTotals[$genre] = ($genreTotals[$genre] ?? 0) + 1;
file_put_contents($genreFile, json_encode($genreTotals, JSON_UNESCAPED_UNICODE), LOCK_EX);

$moodFile = $storageDirectory . '/mood_search_counts.json';
$moodTotals = json_decode(@file_get_contents($moodFile), true) ?: [];
if ($mood !== '') {
    $moodLabel = $moodOptions[$mood];
    $moodTotals[$moodLabel] = ($moodTotals[$moodLabel] ?? 0) + 1;
    file_put_contents($moodFile, json_encode($moodTotals, JSON_UNESCAPED_UNICODE), LOCK_EX);
}
$situationFile = $storageDirectory . '/situation_search_counts.json';
$situationTotals = json_decode(@file_get_contents($situationFile), true) ?: [];
if ($situation !== '') {
    $situationLabel = $situationOptions[$situation];
    $situationTotals[$situationLabel] = ($situationTotals[$situationLabel] ?? 0) + 1;
    file_put_contents($situationFile, json_encode($situationTotals, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

$normalize = static function ($value) {
    $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? $value;
};
// APIから受け取った候補をキーワード一致度で採点し、上位12曲に絞ります。
$queryParts = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$rankedTracks = [];
foreach ($searchData['results'] as $item) {
    $titleText = $item['trackName'] ?? '';
    $artistText = $item['artistName'] ?? '';
    $albumText = $item['collectionName'] ?? '';
    $genreText = $item['primaryGenreName'] ?? '';
    $normalizedQuery = $normalize($query);
    $normalizedTitle = $normalize($titleText);
    $normalizedArtist = $normalize($artistText);
    $normalizedAlbum = $normalize($albumText);
    $score = 0;
    if ($normalizedQuery !== '') {
        if (strpos($normalizedTitle, $normalizedQuery) !== false) $score += 30;
        if (strpos($normalizedArtist, $normalizedQuery) !== false) $score += 25;
        if (strpos($normalizedAlbum, $normalizedQuery) !== false) $score += 8;
        foreach ($queryParts as $part) {
            $token = $normalize($part);
            if ($token === '') continue;
            if (strpos($normalizedTitle, $token) !== false) $score += 10;
            if (strpos($normalizedArtist, $token) !== false) $score += 8;
            if (strpos($normalizedAlbum, $token) !== false) $score += 2;
        }
        // キーワードと無関係な候補は結果から外す。
        if ($score === 0) continue;
    }
    $normalizedGenre = $normalize($genreText);
    if (strpos($normalizedGenre, $normalize($genre)) !== false) $score += 6;
    foreach (preg_split('/\s+/u', trim($mood . ' ' . $situation), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $hint) {
        $normalizedHint = $normalize($hint);
        if ($normalizedHint !== '' && (strpos($normalizedTitle, $normalizedHint) !== false || strpos($normalizedArtist, $normalizedHint) !== false || strpos($normalizedGenre, $normalizedHint) !== false)) $score += 1;
    }
    $rankedTracks[] = ['item' => $item, 'score' => $score];
}
usort($rankedTracks, static fn($a, $b) => $b['score'] <=> $a['score']);
$tracks = [];
foreach (array_slice($rankedTracks, 0, 12) as $ranked) {
    $item = $ranked['item'];
    $tracks[] = [
        'title' => $item['trackName'] ?? 'タイトル不明',
        'id' => (string)($item['trackId'] ?? ''),
        'artist' => $item['artistName'] ?? 'アーティスト不明',
        'genre' => $item['primaryGenreName'] ?? $genre,
        'artwork' => isset($item['artworkUrl100']) ? str_replace('100x100', '300x300', $item['artworkUrl100']) : '',
        'preview' => $item['previewUrl'] ?? '',
        'playCount' => $playCounts[(string)($item['trackId'] ?? '')] ?? 0
    ];
}

echo json_encode(['tracks' => $tracks, 'genreTotals' => $genreTotals, 'moodTotals' => $moodTotals, 'situationTotals' => $situationTotals], JSON_UNESCAPED_UNICODE);
