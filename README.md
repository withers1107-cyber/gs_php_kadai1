1.制作アプリのタイトル
MY PLAY LIST
https://ggg-nin.sakura.ne.jp/gs-php01-kadai/index.html


2.制作アプリの説明

元バイト先の店長とお客さんがよくプレイリスト作りたいけどめんどうだよね、とよくお客さんと話していたので自分だけのプレイリストを作れるアプリしました。
プレイリストを作りやすいイメージで自分が聴いた曲の履歴と、再生した回数表示
曲を簡単に登録できて、
プレイリストにメモを残せる機能をつけました。

3.主な機能
iTunes Search APIから曲とジャケットを呼び出して30秒再生できます。
ーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーー
▫️ 全体の仕組み（PHPとの連携方法）
最初のToDoリストの例ではフォーム送信（<form>）のたびにページが切り替わっていましたが、このコードでは fetch API（非同期通信） を使っています。
• postAction(payload)：操作内容（action）とデータをJSON形式で vote.php にPOST送信し、最新の保存データ（履歴やプレイリスト一覧）をJSONで受け取ります。
• loadHistory()：ページを開いた直後に vote.php?action=history へGET通信を行い、PHP側に保存されている過去の履歴とプレイリストを読み込んで初期表示します。

▫️アンケート集計＆音楽検索機能（searchMusic）
検索フォームが送信されたときに動くメイン機能です。
1. アンケートデータの送信：選択された「ジャンル（genre）」「気分（mood）」「場面（situation）」と検索キーワードを vote.php へ送ります。
2. 集計結果の表示（#genre-summary）：PHP側でカウントされた各項目（ジャンル・気分・場面）の累計回数を data.genreTotals などから受け取り、チップ（タグ）形式で画面上部に表示します。
3. 曲カードの生成（renderTrackCards）：APIから取得した曲情報（ジャケット画像、曲名、アーティスト、再生回数、30秒試聴用URLなど）をもとに、1曲ずつカード型のHTMLを組み立てます。

▫️試聴プレイヤーと再生履歴の自動記録
検索結果やプレイリスト内の <audio> タグが再生（play イベント）されると、自動的にPHPへ通知が飛びます。
• 再生回数・履歴の保存：action: 'trackPlay' を送信し、サーバー側の再生回数をカウントアップするとともに、再生履歴（history）の先頭に追加します。
• 履歴表示と再利用（renderHistory）：履歴一覧を描画するだけでなく、プレイリスト作成フォーム内のセレクトボックス（#played-track-input）にも履歴の曲を自動追加し、「さっき聴いた曲からプレイリストを作る」ことができるようになっています。

▫️プレイリスト管理と連続再生（renderPlaylists）

作成したプレイリストの操作をすべてJavaScriptのDOM操作で実現しています。
• 曲の追加・削除・並べ替え：addToPlaylist / removePlaylistTrack / movePlaylistTrack（↑・↓ボタン）をPHPに送り、返ってきた最新配列で画面を再描画します。
• 連続再生機能（playNextPlaylistTrack）：「連続再生」ボタンを押すと continuousPlaylistId にそのプレイリストのIDを記憶します。1曲目の再生が終わる（ended イベント）と、次の試聴可能な曲（track.preview がある曲）を探して自動で .play() を実行します。


4.次回トライしたいこと

本当は、ジャケットのみアップルミュージックから読み込んで、
YouTubeのAPIと連携してフル再生できるようにしたかったので、チャレンジしたいです。
アップルミュージックの上位曲がカテゴリーでは出やすいので検索の精度を上げたいです。


5.備考

ファイル構成に悩みました。
調べたところ、テキストを入れる場所と音楽の履歴を入れる場所はJSONで分けた方がいいらしいでした。

⭐︎セキュリティ
.htaccess
保護対象となるファイル名を正規表現で指定して
指定した6つのJSONファイルに対して、Webブラウザからの直接アクセスを完全に禁止（403 Forbiddenエラーにする）する役割をつけています。

ーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーーー
1. vote.php の全体構造

フロントエンドの fetch('vote.php', ...) からのリクエストを受け取り、以下のように処理が分岐します。
1. ヘッダー設定とリクエスト判別
	• 常にJSONを返すため header('Content-Type: application/json; charset=utf-8'); を指定します。
	• GET リクエスト（?action=history）なら初期データ（履歴とプレイリスト）を返し、POST リクエストなら file_get_contents('php://input') でJavaScriptから送られたJSONを読み取ります。
2. JSONファイルの安全な読み書き関数（flock の活用）
	• 最初のToDoリストで学んだ fopen と flock を使い、複数人が同時にアクセスしてもJSONファイルが壊れないように排他ロック（LOCK_EX）をかけて読み書きします。
3. 音楽検索＆アンケート集計（action === 'genreSearch'）
	• 選ばれた「ジャンル・気分・場面」をそれぞれの集計JSON（genre_search_counts.json など）に +1 して保存します。
	• 検索キーワードを組み合わせて外部API（iTunes Search APIなど）にリクエストを送り、曲名・アーティスト名・ジャケット画像・30秒試聴URL（previewUrl）を整形して返します。
4. 再生回数と履歴の記録（action === 'trackPlay'）
	• 再生された曲IDのカウントを増やし（track_play_counts.json）、再生履歴（play_history.json）の先頭（array_unshift）に新しい履歴を追加します。
5. プレイリスト操作（createPlaylist / addToPlaylist / movePlaylistTrack / deletePlaylist など）
	• playlists.json を読み込み、IDを照合して配列の追加・削除・要素の入れ替え（並べ替え）を行い、上書き保存して最新の playlists 配列を返します。

