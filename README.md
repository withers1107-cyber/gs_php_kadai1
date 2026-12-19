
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


gs-php01-kadai/
├── index.html                      # メイン画面（検索・プレイリスト・履歴UI）
├── style.css                       # スタイルシート
├── script.js                       # 非同期通信・DOM描画・連続再生ロジック
├── vote.php                        # API連携・集計・JSON読み書き処理
├── .htaccess                       # JSONファイル直アクセス禁止設定
└── *.json                          # 各種保存データ（自動生成・非公開）



5. 今後の課題・次回トライしたいこと

• フル再生機能の実装: ジャケット画像やメタデータはiTunes Search APIから取得しつつ、YouTube Data API / IFrame Player APIと連携して楽曲のフル再生ができるように拡張したいです。
• 検索精度の向上: カテゴリー検索時にiTunes側の人気上位曲に偏りやすいため、検索クエリの組み立てロジックや絞り込み条件を工夫し、気分・シチュエーションによりマッチした楽曲がヒットするよう改善します。
