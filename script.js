// 画面に表示するジャンル名と、検索結果・プレイリストの一時状態です。
const genreNames = {'j-pop':'J-Pop',pop:'Pop',rock:'Rock','hip-hop':'Hip-Hop / Rap','r&b':'R&B / Soul',electronic:'Electronic / Dance',jazz:'Jazz',classical:'Classical',anime:'Anime',country:'Country',reggae:'Reggae',folk:'Folk'};
let playlists = [];
let currentTracks = [];
let continuousPlaylistId = null;

// 連続再生中のプレイリストボタン表示を更新します。
function updateContinuousButtons() {
  document.querySelectorAll('[data-continuous-playlist]').forEach(button => {
    button.textContent = button.dataset.continuousPlaylist === continuousPlaylistId ? '連続再生を停止' : '連続再生';
  });
}

// プレイリスト内の曲に対応するaudio要素を探します。
function findPlaylistAudio(playlistId, trackId) {
  return [...document.querySelectorAll('audio[data-playlist-id]')].find(audio => audio.dataset.playlistId === playlistId && audio.dataset.trackId === trackId);
}

// 再生中の曲が終わったら、同じプレイリストの次の試聴可能曲を再生します。
function playNextPlaylistTrack(playlist, currentTrackId) {
  const latestPlaylist = playlists.find(item => item.id === playlist.id);
  if (!latestPlaylist || continuousPlaylistId !== playlist.id) return;
  const currentIndex = latestPlaylist.tracks.findIndex(track => track.id === currentTrackId);
  const nextTrack = latestPlaylist.tracks.slice(currentIndex + 1).find(track => track.preview);
  if (!nextTrack) {
    continuousPlaylistId = null;
    updateContinuousButtons();
    return;
  }
  const nextAudio = findPlaylistAudio(playlist.id, nextTrack.id);
  if (nextAudio) nextAudio.play().catch(() => { continuousPlaylistId = null; updateContinuousButtons(); });
}

// 再生履歴を表示し、プレイリスト作成フォームの曲選択欄も更新します。
function renderHistory(history) {
  const playedTrackSelect = document.getElementById('played-track-input');
  playedTrackSelect.replaceChildren();
  const emptyOption = document.createElement('option');
  emptyOption.value = '';
  emptyOption.textContent = '再生履歴から曲を追加（任意）';
  playedTrackSelect.append(emptyOption);
  history.forEach(track => {
    const option = document.createElement('option');
    option.value = track.entryId;
    option.textContent = `${track.title} — ${track.artist} (${new Date(track.playedAt).toLocaleString()})`;
    playedTrackSelect.append(option);
  });
  const container = document.getElementById('play-history');
  if (!container) return;
  container.replaceChildren();
  if (!history.length) { container.textContent = 'まだ再生履歴はありません。'; return; }
  history.forEach(track => {
    const row = document.createElement('div'); row.className = 'history-item';
    const image = document.createElement('img'); image.src = track.artwork || ''; image.alt = '';
    const info = document.createElement('div'); info.className = 'history-info';
    const title = document.createElement('strong'); title.textContent = track.title;
    const details = document.createElement('small'); details.textContent = `${track.artist} · ${track.genre} · ${new Date(track.playedAt).toLocaleString()}`;
    const remove = document.createElement('button'); remove.type = 'button'; remove.textContent = '削除';
    remove.addEventListener('click', async () => {
      if (!confirm(`「${track.title}」を再生履歴から削除しますか？`)) return;
      try { const data = await postAction({action:'deleteHistoryItem', entryId:track.entryId}); renderHistory(data.history || []); }
      catch (error) { document.getElementById('message').textContent = error.message; }
    });
    info.append(title, details); row.append(image, info, remove); container.append(row);
  });
}

// プレイリスト、メモ、再生・削除・並べ替えボタンを画面に描画します。
function renderPlaylists() {
  const container = document.getElementById('playlist-list');
  container.replaceChildren();
  if (!playlists.length) { container.textContent = 'プレイリストはまだありません。'; return; }
  playlists.forEach(playlist => {
    const card = document.createElement('section'); card.className = 'playlist-card';
    const heading = document.createElement('div'); heading.className = 'playlist-heading';
    const name = document.createElement('h3'); name.textContent = `${playlist.name} (${playlist.tracks.length}曲)`;
    const headingActions = document.createElement('div');
    const continuousButton = document.createElement('button'); continuousButton.type = 'button'; continuousButton.dataset.continuousPlaylist = playlist.id;
    continuousButton.addEventListener('click', () => {
      if (continuousPlaylistId === playlist.id) {
        continuousPlaylistId = null;
        card.querySelectorAll('audio').forEach(audio => audio.pause());
        updateContinuousButtons();
        return;
      }
      const firstTrack = playlist.tracks.find(track => track.preview);
      if (!firstTrack) { document.getElementById('message').textContent = 'このプレイリストには再生できる試聴音源がありません。'; return; }
      continuousPlaylistId = playlist.id;
      updateContinuousButtons();
      const firstAudio = findPlaylistAudio(playlist.id, firstTrack.id);
      if (firstAudio) firstAudio.play().catch(() => { continuousPlaylistId = null; updateContinuousButtons(); });
    });
    const deletePlaylistButton = document.createElement('button'); deletePlaylistButton.type = 'button'; deletePlaylistButton.textContent = 'プレイリストを削除';
    deletePlaylistButton.addEventListener('click', async () => {
      if (!confirm(`プレイリスト「${playlist.name}」と登録曲をすべて削除しますか？`)) return;
      try {
        const data = await postAction({action:'deletePlaylist', playlistId:playlist.id});
        if (continuousPlaylistId === playlist.id) continuousPlaylistId = null;
        playlists = data.playlists; renderPlaylists(); renderTrackCards();
      } catch (error) { document.getElementById('message').textContent = error.message; }
    });
    headingActions.append(continuousButton, deletePlaylistButton);
    heading.append(name, headingActions); card.append(heading);
    continuousButton.textContent = continuousPlaylistId === playlist.id ? '連続再生を停止' : '連続再生';
    const memoDetails = document.createElement('details'); memoDetails.className = 'playlist-memo-details';
    const memoSummary = document.createElement('summary'); memoSummary.textContent = 'メモを見る';
    const memo = document.createElement('p'); memo.className = 'playlist-memo';
    memo.textContent = playlist.memo || 'このプレイリストにはメモがありません。';
    memoDetails.append(memoSummary, memo); card.append(memoDetails);
    if (!playlist.tracks.length) {
      const empty = document.createElement('div'); empty.className = 'playlist-track'; empty.textContent = '曲を追加してください。'; card.append(empty);
    }
    playlist.tracks.forEach((track, index) => {
      const item = document.createElement('div'); item.className = 'playlist-track-row';
      const title = document.createElement('span'); title.className = 'playlist-track-title'; title.textContent = `${index + 1}. ${track.title} — ${track.artist}`; item.append(title);
      if (track.preview) {
        const audio = document.createElement('audio'); audio.controls = true; audio.src = track.preview;
        audio.dataset.playlistId = playlist.id;
        audio.dataset.trackId = track.id;
        audio.addEventListener('play', async () => {
          try {
            const data = await postAction({action:'trackPlay', trackId:track.id, title:track.title, artist:track.artist, genre:track.genre, artwork:track.artwork, preview:track.preview});
            renderHistory(data.history || []);
          } catch (error) { document.getElementById('message').textContent = error.message; }
        });
        audio.addEventListener('ended', () => playNextPlaylistTrack(playlist, track.id));
        item.append(audio);
      }
      const moveButton = (label, direction, disabled) => {
        const button = document.createElement('button'); button.type = 'button'; button.textContent = label; button.disabled = disabled;
        button.addEventListener('click', async () => {
          try { const data = await postAction({action:'movePlaylistTrack', playlistId:playlist.id, trackId:track.id, direction}); playlists = data.playlists; renderPlaylists(); }
          catch (error) { document.getElementById('message').textContent = error.message; }
        });
        item.append(button);
      };
      moveButton('↑', 'up', index === 0);
      moveButton('↓', 'down', index === playlist.tracks.length - 1);
      const remove = document.createElement('button'); remove.type = 'button'; remove.textContent = '削除';
      remove.addEventListener('click', async () => {
        if (!confirm(`「${track.title}」を「${playlist.name}」から削除しますか？`)) return;
        try { const data = await postAction({action:'removePlaylistTrack', playlistId:playlist.id, trackId:track.id}); playlists = data.playlists; renderPlaylists(); }
        catch (error) { document.getElementById('message').textContent = error.message; }
      });
      item.append(remove); card.append(item);
    });
    container.append(card);
  });
}

// PHPへJSONを送信し、エラーが返った場合は呼び出し元へ伝えます。
async function postAction(payload) {
  const response = await fetch('vote.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)});
  const data = await response.json();
  if (!response.ok) throw new Error(data.error || '処理に失敗しました');
  return data;
}

// 検索結果カードを作り、登録ボタンと試聴プレイヤーを設定します。
function renderTrackCards() {
  const results = document.getElementById('genre-tracks');
  results.replaceChildren();
  currentTracks.forEach(track => {
    const card = document.createElement('article'); card.className = 'track-card';
    const artwork = document.createElement('img'); artwork.src = track.artwork; artwork.alt = '';
    const title = document.createElement('div'); title.className = 'track-title'; title.textContent = track.title;
    const artist = document.createElement('div'); artist.className = 'track-artist'; artist.textContent = `${track.artist} · ${track.genre}`;
    const playCount = document.createElement('div'); playCount.className = 'play-count'; playCount.textContent = `再生回数: ${track.playCount} 回`;
    card.append(artwork,title,artist,playCount);
    const actions = document.createElement('div'); actions.className = 'track-actions';
    const select = document.createElement('select');
    if (!playlists.length) {
      const option = document.createElement('option'); option.textContent = 'プレイリストを先に作成'; option.value = ''; select.append(option); select.disabled = true;
    } else {
      playlists.forEach(playlist => { const option = document.createElement('option'); option.value = playlist.id; option.textContent = playlist.name; select.append(option); });
    }
    const addButton = document.createElement('button'); addButton.type = 'button'; addButton.textContent = 'プレイリストに登録';
    addButton.addEventListener('click', async () => {
      if (!playlists.length) {
        document.getElementById('message').textContent = '先にプレイリストを作成してください。';
        document.getElementById('playlist-name').focus();
        document.getElementById('create-playlist-form').scrollIntoView({behavior:'smooth', block:'center'});
        return;
      }
      try {
        const data = await postAction({action:'addToPlaylist', playlistId:select.value, trackId:track.id, title:track.title, artist:track.artist, genre:track.genre, artwork:track.artwork, preview:track.preview});
        playlists = data.playlists; renderPlaylists(); addButton.textContent = '登録済み';
      } catch (error) { document.getElementById('message').textContent = error.message; }
    });
    actions.append(select,addButton); card.append(actions);
    if (track.preview) {
      const audio = document.createElement('audio'); audio.controls = true; audio.src = track.preview;
      audio.addEventListener('play', async () => {
        try {
          const data = await postAction({action:'trackPlay', trackId:track.id, title:track.title, artist:track.artist, genre:track.genre, artwork:track.artwork, preview:track.preview});
          track.playCount = data.playCount;
          playCount.textContent = `再生回数: ${data.playCount} 回`;
          renderHistory(data.history || []);
        } catch (error) { console.error('再生回数を記録できませんでした', error); }
      });
      card.append(audio);
    }
    results.append(card);
  });
}

// プレイリスト名・メモ・履歴から選んだ曲をPHPへ送り、作成後に画面を更新します。
document.getElementById('create-playlist-form').addEventListener('submit', async event => {
  event.preventDefault();
  const input = document.getElementById('playlist-name');
  const memoInput = document.getElementById('playlist-memo');
  try {
    const data = await postAction({action:'createPlaylist', name:input.value.trim(), memo:memoInput.value.trim(), playedEntryId:document.getElementById('played-track-input').value});
    playlists = data.playlists; input.value = ''; memoInput.value = ''; document.getElementById('played-track-input').value = ''; renderPlaylists(); renderTrackCards();
  } catch (error) { document.getElementById('message').textContent = error.message; }
});

// ページ表示時にPHPから履歴とプレイリストを読み込みます。
async function loadHistory() {
  try {
    const response = await fetch('vote.php?action=history');
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || '保存データを読み込めませんでした');
    renderHistory(data.history || []);
    playlists = data.playlists || [];
    renderPlaylists();
  } catch (error) {
    document.getElementById('play-history').textContent = `保存データを読み込めませんでした: ${error.message}`;
  }
}

loadHistory();

// 入力されたジャンル・気分・場面・キーワードで曲を検索します。
async function searchMusic(event) {
  event.preventDefault();
  const button = document.getElementById('search-button');
  const results = document.getElementById('genre-tracks');
  const message = document.getElementById('message');
  button.disabled = true;
  message.textContent = '検索中...';
  results.replaceChildren();
  try {
    const response = await fetch('vote.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body:JSON.stringify({action:'genreSearch', genre:document.getElementById('genre-input').value, mood:document.getElementById('mood-input').value, situation:document.getElementById('situation-input').value, query:document.getElementById('music-query').value.trim()})
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || '検索に失敗しました');
    const summary = [
      ...Object.entries(data.genreTotals).map(([key,count]) => `${genreNames[key] || key}: ${count} 回`),
      ...Object.entries(data.moodTotals).map(([key,count]) => `${key}: ${count} 回`),
      ...Object.entries(data.situationTotals).map(([key,count]) => `${key}: ${count} 回`)
    ];
    document.getElementById('genre-summary').replaceChildren(...summary.map(label => { const chip = document.createElement('span'); chip.className = 'genre-chip'; chip.textContent = label; return chip; }));
    if (!data.tracks.length) { message.textContent = '曲が見つかりませんでした。検索語を変えてみてください。'; return; }
    message.textContent = `${data.tracks.length} 曲が見つかりました`;
    currentTracks = data.tracks;
    renderTrackCards();
  } catch (error) { message.textContent = error.message; }
  finally { button.disabled = false; }
}
