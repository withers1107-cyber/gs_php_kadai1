
MY PLAY LIST

デモURL: https://ggg-nin.sakura.ne.jp/gs-php01-kadai/index.html

1. アプリの概要・制作背景

元バイト先の店長とお客さんが「自分好みのプレイリストを作りたいけれど、
1から作るのは面倒だよね」と話していたことをきっかけに制作した、直感的に自分だけのプレイリストを作成・管理できるWebアプリです。
聴いた曲の自動履歴保存や再生回数の可視化により、「さっき聴いて気に入った曲」を迷わずプレイリストへ登録できる体験を目指しました。
また、プレイリストごとにメモを残せる機能も備えています。

2. 主な機能

• 音楽検索＆試聴機能

	• iTunes Search API と連携し、ジャンル（12種）・気分（7種）・シチュエーション（8種）・フリーワードから楽曲を検索できます。
	• ジャケット画像、曲名、アーティスト名、累計再生回数をカード形式で一覧表示し、30秒間の試聴が可能です。
• 検索傾向のリアルタイム集計（アンケート機能）

	• 検索時に選択された「ジャンル」「気分」「シチュエーション」をサーバー側で自動集計し、人気の検索傾向をチップ形式で可視化します。
• 再生履歴・再生回数の自動記録

	• 試聴プレイヤーを再生すると、曲ごとの累計再生回数がカウントアップされ、自分の再生履歴に自動追加されます。
• プレイリスト作成・編集・連続再生

	• 検索結果や再生履歴からワンクリックでプレイリストへ曲を追加できます。
	• プレイリストのメモ保存、曲順の並べ替え（↑・↓）、曲の削除、プレイリスト内の試聴音源を順番に流す連続再生機能を搭載しています。

3. システム構成・技術的な工夫


使用技術

• フロントエンド: HTML5 / CSS3 / JavaScript (Vanilla JS, Fetch API)
• バックエンド: PHP 8.x
• 外部API: iTunes Search API
• データ保存 / サーバー設定: JSONファイルベース保存 / Apache (.htaccess)

フロントエンドとバックエンドの非同期連携（fetch + vote.php）

画面遷移なしで快適な操作感を実現するため、JavaScriptの fetch APIを用いて vote.php とJSON形式で非同期通信を行っています。
• 初期表示（GET）: vote.php?action=history から過去の再生履歴とプレイリストを読み込み、DOM操作で動的に描画します。
• 各種アクション（POST）: 検索集計（genreSearch）、再生記録（trackPlay）、プレイリスト操作（createPlaylist / addToPlaylist / movePlaylistTrack / removePlaylistTrack / deletePlaylist）をJSONペイロードで送信し、最新データを受け取って画面を再描画します。

データ設計と排他制御

• 役割ごとのJSON分割: テキストデータと音楽履歴・集計データを整理するため、用途別に6つのJSONファイル（play_history.json、playlists.json、track_play_counts.json、genre_search_counts.json、mood_search_counts.json、situation_search_counts.json）に分割して管理しています。
• ファイルの排他制御: 複数アクセスによるデータ破損を防ぐため、PHPの fopen と flock（共有ロック LOCK_SH / 排他ロック LOCK_EX）を用いた安全な読み書き処理を実装しました。

セキュリティ対策

• JSONファイルへの直接アクセス制限: .htaccess の <FilesMatch> と正規表現を使用し、保存用JSONファイル6種に対するブラウザからの直接アクセスをすべて遮断（Require all denied / 403 Forbidden）しています。
• XSS対策: フロントエンドでのHTML生成時に innerHTML を使わず、document.createElement と textContent を徹底しています。

<img width="614" height="182" alt="diagram" src="https://github.com/user-attachments/assets/1411e96c-358d-42a2-a94c-c5dc7361f095" />
<svg class="dark " xmlns="http://www.w3.org/2000/svg" viewBox="0 0 614.2 182" width="614.2" height="182" id="mf98153__root" data-diagram-type="ascii"><g class="mercat mercat-ascii"><g class="m-edge" id="mf98153__edge__pt__a1__0" data-role="connector"><line x1="19.25" y1="47" x2="36.25" y2="47" class="m-path bus-line"/></g><g class="m-edge" id="mf98153__edge__pt__a3__0" data-role="connector"><line x1="19.25" y1="69" x2="36.25" y2="69" class="m-path bus-line"/></g><g class="m-edge" id="mf98153__edge__pt__a5__0" data-role="connector"><line x1="19.25" y1="91" x2="36.25" y2="91" class="m-path bus-line"/></g><g class="m-edge" id="mf98153__edge__pt__a7__0" data-role="connector"><line x1="19.25" y1="113" x2="36.25" y2="113" class="m-path bus-line"/></g><g class="m-edge" id="mf98153__edge__pt__a9__0" data-role="connector"><line x1="19.25" y1="135" x2="36.25" y2="135" class="m-path bus-line"/></g><g class="m-edge" id="mf98153__edge__pt__a11__0" data-role="connector"><line x1="19.25" y1="157" x2="36.25" y2="157" class="m-path bus-line"/></g><g class="m-edge" id="mf98153__edge__pt__pt__0" data-role="connector"><line x1="19.25" y1="47" x2="19.25" y2="157" class="m-path bus-line"/></g><g class="m-node m-note" id="mf98153__note__a0" data-role="annotation"><text x="15" y="25" class="m-label t-label annotation-text" text-anchor="start">gs-php01-kadai/</text></g><g class="m-node m-note" id="mf98153__note__a1" data-role="annotation"><text x="49" y="47" class="m-label t-label annotation-text" text-anchor="start">index.html</text></g><g class="m-node m-note" id="mf98153__note__a2" data-role="annotation"><text x="321" y="47" class="m-label t-label annotation-text" text-anchor="start"># メイン画面（検索・プレイリスト・履歴UI）</text></g><g class="m-node m-note" id="mf98153__note__a3" data-role="annotation"><text x="49" y="69" class="m-label t-label annotation-text" text-anchor="start">style.css</text></g><g class="m-node m-note" id="mf98153__note__a4" data-role="annotation"><text x="321" y="69" class="m-label t-label annotation-text" text-anchor="start"># スタイルシート</text></g><g class="m-node m-note" id="mf98153__note__a5" data-role="annotation"><text x="49" y="91" class="m-label t-label annotation-text" text-anchor="start">script.js</text></g><g class="m-node m-note" id="mf98153__note__a6" data-role="annotation"><text x="321" y="91" class="m-label t-label annotation-text" text-anchor="start"># 非同期通信・DOM描画・連続再生ロジック</text></g><g class="m-node m-note" id="mf98153__note__a7" data-role="annotation"><text x="49" y="113" class="m-label t-label annotation-text" text-anchor="start">vote.php</text></g><g class="m-node m-note" id="mf98153__note__a8" data-role="annotation"><text x="321" y="113" class="m-label t-label annotation-text" text-anchor="start"># API連携・集計・JSON読み書き処理</text></g><g class="m-node m-note" id="mf98153__note__a9" data-role="annotation"><text x="49" y="135" class="m-label t-label annotation-text" text-anchor="start">.htaccess</text></g><g class="m-node m-note" id="mf98153__note__a10" data-role="annotation"><text x="321" y="135" class="m-label t-label annotation-text" text-anchor="start"># JSONファイル直アクセス禁止設定</text></g><g class="m-node m-note" id="mf98153__note__a11" data-role="annotation"><text x="49" y="157" class="m-label t-label annotation-text" text-anchor="start">*.json</text></g><g class="m-node m-note" id="mf98153__note__a12" data-role="annotation"><text x="321" y="157" class="m-label t-label annotation-text" text-anchor="start"># 各種保存データ（自動生成・非公開）</text></g></g></svg>


5. 今後の課題・次回トライしたいこと

• フル再生機能の実装: ジャケット画像やメタデータはiTunes Search APIから取得しつつ、YouTube Data API / IFrame Player APIと連携して楽曲のフル再生ができるように拡張したいです。
• 検索精度の向上: カテゴリー検索時にiTunes側の人気上位曲に偏りやすいため、検索クエリの組み立てロジックや絞り込み条件を工夫し、気分・シチュエーションによりマッチした楽曲がヒットするよう改善します。
