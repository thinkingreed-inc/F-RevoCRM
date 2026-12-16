# 更新履歴

# F-RevoCRM8.1.1
## アップグレード方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - WebComponentsをビルドしてください
   ```bash
   cd assets/react-web-components
   npm install
   npm run build
   ```
 - 以下のURLにアクセスし、マイグレーションを実施してください。
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

## What's Changed
* [修正] #1889 ドキュメント画面の調整と、並列実行で不安定だった E2E の修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1890
* [修正] #1908 新規インストール時にシステム変数の保存が失敗しインストールが中断する問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1909
* [修正] #1910 新規インストール時にブロック ID・項目 ID がずれてインストールが中断する問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1911
* #969 レポートで関連モジュールのカスタム項目のみで絞り込むとSQLエラーになる問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1915
* #1914 レポートで関連モジュールの担当を表示項目にするとSQLエラーになる問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1916
* [修正] thinkingreed-inc#1917 Webフォームから送信すると Fatal error になりレコードが作成されない by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1918
* Fix/950-リスト表示でページを指定して遷移する際の総ページ数がおかしい by @chukkoo in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1561
* #1921 ポップアップの総ページ数と関連リストの総件数が正しく表示されない問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1922
* [修正] #1929 E2E CI のランナーを ubuntu-24.04 に固定し Playwright の chromium 非対応エラーを回避 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1930
* [修正] GitHub Actions のアクションを Node.js 24 対応版に更新 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1948
* [修正] ユーザー参照項目の候補検索で上司・部下関係にあるユーザーが表示されない問題を修正した by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1888
* #1903 サイドバーのカスタムモジュールのアイコンがずれる不具合を修正 by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1904
* [修正] #1956 カレンダーから既存の活動を編集・複製すると関連・ご担当者様名が正しく復元されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1957
* #1892 メール送信時にテキスト版の本文が文字化けする不具合を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1958
* [ドキュメント] CLAUDE.md にテーブル作成時の照合順序（utf8mb4_general_ci）の指示を追加 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1962
* [修正] #1967 インポート結果画面の「最新のインポートを取り消す」でレコードが削除されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1968
* [修正] #1974 クイック作成の選択肢をトラックパッドのタップで選択できないことがある by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1975
* [修正] #1974 複数選択肢をマウスで選択した後、キー操作が画面側に渡ってしまう by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1976
* [修正] #2007 インポートで表示名が複数項目のモジュールを参照する項目をマッチング項目にすると新規作成される by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/2009
* [修正] 入力値の扱い・権限判定・表示処理などの見直し by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/2024

## セキュリティに関する修正 / Security
本バージョンにはセキュリティに関する修正が含まれます。できるだけ早い更新をお勧めします。
This release contains security fixes. We recommend updating as soon as possible.

## 謝辞 / Acknowledgements
脆弱性をご報告いただいた [kta1kri](https://github.com/kta1kri) さんに感謝いたします。
Thanks to [kta1kri](https://github.com/kta1kri) for reporting the vulnerabilities.

**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v8.1.0...v8.1.1


# F-RevoCRM8.1.0
## アップグレード方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - WebComponentsをビルドしてください
   ```bash
   cd assets/react-web-components
   npm install
   npm run build
   ```
 - 以下のURLにアクセスし、マイグレーションを実施してください。
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

## 破壊的変更
* **ドキュメントの公開範囲がフォルダ権限に一本化**: 共有ルール（設定 > 共有ルール）の対象から外れました
  - マイグレーションでドキュメントの共有設定を「公開」に戻し、ドキュメントに設定したカスタムの共有ルールを削除します。元に戻せないため、適用前に現在の設定を控えてください
  - アップグレード直後は既存フォルダが「全員: 編集可能」で初期化されます。非公開運用をしていた環境は、アップグレード後にフォルダ権限を設定し直してください
* **ドキュメント一覧の刷新**: 一覧は React 製の新画面になりました
  - 旧一覧は `view=ListLegacy` として残置しています（URL 直接指定でアクセス可能）
  - 旧一覧は従来どおり共有ルールで絞られるため、新旧UIで表示されるレコードの範囲が異なります
* **添付ファイルの一時領域**: 分割アップロードのため `storage/chunk_uploads/` に実サイズ分の一時ファイルを作ります。アップロード中は一時的にファイルサイズの2倍の空き容量が必要です

## What's Changed
* [修正] #1808 クイック作成のToDoで保存できない・開始時刻の入力欄が表示されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1809
* ヘッダー(グローバルナビ)のレイアウトをFlexboxで書き直す (#1815) by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1816
* [修正] #1817 概要ページの活動ペインからのステータス変更で行動種別・公開範囲が上書きされる問題 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1818
* ヘッダー(グローバルナビ)のドロップダウンが画面外にめり込む不具合を修正 (#1815) by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1820
* [修正] #1625 #1829 #1830 テンプレート一括削除・iCalインポート・Webフォーム編集の Fatal error を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1831
* Feature/e2e 共通機能追加 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1702
* [要望] #1832 PHPUnit 実行環境と静的解析ツール（php-cs-fixer / phpstan）を導入 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1833
* [修正] #1839 非管理者で活動/ToDo の詳細内容が保存されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1840
* [修正] #1823 スケジューラーの実行を安定化（並列実行・異常終了耐性・実行タイミング指定・実行ログ・管理画面） by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1824
* [修正] #1857 招待された参加者の活動から繰り返し予定を更新できない問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1858
* [修正] #1859 繰り返し活動を「以降の活動を含む」で更新しても編集した回にしか反映されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1860
* [要望] #77 utf8mb4 対応（絵文字・4バイト文字の保存に対応） by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1853
* [修正] #1850 ログファイルのパーミッションを 0666 に修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1856
* [修正] #1799 メールアドレス項目が非表示のときメールタブが開けない by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1800
* [修正] #1784 ログイン後にapis/actionsのデータが表示される不具合 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1785
* Fix/1767-[不具合] URL型項目のクイック編集で初回のみHTMLタグ（<a>タグ）が入力欄に表示される by @chukkoo in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1770
* [修正] #1711 リマインダーメールの文字化け・翻訳不備 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1712
* Fix/1765　見積等の品目に表示名称の欄を追加 by @Maromii in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1790
* Req/1501 add createdby modifiedby fields script by @KokiAdachi0213 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1502
* Fix/1657-[要望] カレンダーに共有メモを表示してほしい by @chukkoo in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1665
* [要望] #1759 リストで複数の条件でソートできるようにした by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1867
* [修正] #1646 #1862 空きチェックへのToDo混入とクイック作成の重複チェック漏れを修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1863
* [改善] #1486 未使用の data-userkbn を削除し getValidator のキャッシュキーを保護 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1870
* [修正] #1474 更新履歴の「その他」で履歴が重複表示・欠落する問題 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1869
* [修正] E2E の Accounts 削除 / ログイン履歴テストの flaky を解消 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1871
* 詳細画面で複数選択項目の値を消える  by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1519
* [要望] #1429 マイグレーション実行ごとに Vtiger_Cache をクリア by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1851
* [改善] #1469 システム変数設定画面の使いづらさを改善（#1496 引き継ぎ） by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1872
* [要望] #1773 テキスト項目内のURLを自動リンク表示（#1793 引き継ぎ・レビュー指摘対応） by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1875
* [修正] #1562 カレンダーの活動のドラッグ・リサイズ中に吹き出しが表示される by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1876
* [修正] #1205 ごみ箱のモジュール一覧で権限制御が効かない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1879
* [修正] #1553 FAQのコメントブロックを廃止 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1880
* [修正] E2E の権限ファイル競合で管理設定テストが不定期に落ちる問題を回避した by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1881
* Fix/#1658 ドキュメント機能を刷新 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1659
* [改善] E2E のローカル実行でも 1 回リトライするようにした by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1882


**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v8.0.4...v8.1.0


# F-RevoCRM8.0.4
## アップグレード方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - WebComponentsをビルドしてください
   ```bash
   cd assets/react-web-components
   npm install
   npm run build
   ```
 - 以下のURLにアクセスし、マイグレーションを実施してください。
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

## What's Changed
* [修正] #1796 インポート 参照項目の値がカンマで分割され参照が解決できない by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1797
* [修正] Enterprise版で修正済みの不具合9件を標準版へ取り込み by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1802
* [修正] Header.tplのJSコンテキストXSS（_META / _EXTENSIONMETA / _USERMETA） by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1803

**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v8.0.3...v8.0.4


# F-RevoCRM8.0.3
## アップグレード方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - WebComponentsをビルドしてください
   ```bash
   cd assets/react-web-components
   npm install
   npm run build
   ```
 - 以下のURLにアクセスし、マイグレーションを実施してください。
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

## What's Changed
* Fix/#1632 共有カレンダーで長い役割名を選択するとレイアウトが崩れる問題を修正 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1633
* Fix/#1634 カレンダーで活動の文字数が多い場合は内部でスクロールするように修正 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1635
* Fix/#1629 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1630
* #1606 [不具合] インポート 非表示にした必須項目があるとすべて失敗になる by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1607
* Fix/#1608 web-componentsのファイルパスにバージョン情報が含まれるように修正 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1609
* #1610 [不具合]顧客企業 番地（請求先）がテキストエリアなのに250文字以上入力できない by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1611
* #1616 受注の繰り返し請求情報ブロック内の非必須項目が必須扱いとなる不具合を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1619
* バグ修正: ドキュメントの選択状態とフォルダ絞り込みの不具合を修正 (#1623) by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1624
* Fix/945-Potentialsのclosingdateにデフォルト値で今日の日付を指定できるようにしてほしい by @chukkoo in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1596
* fix_1566_カレンダーで時間を範囲指定して活動登録できない by @Maromii in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1584
* Fix/1558 日報モジュールの「日報/週報」の項目を選択できないように修正 by @Maromii in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1622
* Fix/1557-List画面を表示した際にエラーが表示される by @chukkoo in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1591
* fix: 代表項目(ラベル)の改善 — cf列対応(#1574) + HelpDesk/DocumentsのDB移行・ハードコード撤去 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1654
* fix/1531 製品・価格表の選択ポップアップで発生するエラーを修正 by @Maromii in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1604
* Fix/1529-[不具合] 見積のインポートに失敗する by @chukkoo in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1639
* 金額をカンマ付きで入れると途中で切れるバグを修正 by @Maromii in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1546
* #1664 クイック作成参照フィールドのハーフモーダル一覧を更新日時順に変更 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1667
* #1533 製品-発注の関連リスト重複を削除するマイグレーション追加 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1636
* CLAUDE.md を整備する（最小構成） by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1650
* fix: JoditEditorのenter設定を'p'から'br'に変更 (#1662) by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1663
* Fix/#1651 メールコンバーターでMessage-IDが同一の場合でも別メールであれば取り込まれるように修正 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1655
* #1571 活動のクイック作成時、未来の予定を完了に設定出来ないよう修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1676
* [要望] Import画面に、Workflow等の自動処理が動かない旨の説明を追加 #1672 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1675
* feat(#1640): HealthCheck用のエンドポイントを追加 (Web + DB) by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1647
* #1512 vtiger_crmentityへの参照をbasetableに置換 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1513
* Fix/1569-クイック作成のドキュメント吹き出しのデザイン崩れを修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1578
* 不具合]複数選択項目を空の状態で保存すると画面がフリーズする  by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1516
* #1660 [不具合]項目設定 関連 もしくは 重複防止 タブを選択した状態で モジュールを切り替えるとエラーになる by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1661
* Fix/#1500 MySQL8.4対応 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1628
* Fix/#1190 概要の活動をweb-component化することでさらに表示の動作を改善 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1567
* Fix/#1612 PHP8.5対応 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1613
* メール送信制御追加 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1492
* Fix1652-[要望]日付型項目のデフォルト値設定UIに「本日(TODAY)」選択肢を追加し、UI上から存在が分かるようにしたい by @chukkoo in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1668
* Fix/1532 親の製品の関連付けが削除できない不具合を修正 by @Maromii in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1669
* #1482 メールの不具合修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1489
* [要望] Import画面の注意書きに重複制御の挙動（項目設定の重複制御は動かずインポート設定が優先）を追記 #1672 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1680
* [改善] Docker構成のMySQLを8.0から8.4に更新 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1681
* [修正] CSPヘッダーを動的生成に変更し、開発モードのweb-componentsを修正 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1683
* [修正] アクセスキーの変更が成功しても失敗と表示される不具合を修正 (#1696) by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1697
* [修正] 個人設定「ユーザー情報」「カレンダー設定」画面でヘッダーのアプリメニューが表示されない不具合を修正 (#1694) by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1695
* [追加] E2Eテスト（Playwright）と GitHub Actions での自動実行 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1699
* web-components: 依存一括最新化＋推奨Node.js v22化＋CI追加（Vite 5→8 / React 18→19 ほか） by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1693
* [修正] 品目名インライン検索が動作しない不具合を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1705
* [修正] サービス一覧が表示されない不具合を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1706
* [修正] #1707 スマホ・PC表示でのインポート画面／ユーザー管理画面のレイアウト崩れ by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1708
* [修正] #1709 スマホ表示でメールマネージャー画面のレイアウト崩れ by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1710
* [修正] #1717 チケット概要画面で幅768–1199pxのとき主要項目・ドキュメントペインが表示されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1719
* [修正] #1720 項目設定 必須日付項目のデフォルト値を削除できない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1721
* [修正] #1722 iPhoneでメール送信TO検索結果タップ時に同一メールアドレスが2件設定される by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1723
* [修正] #1725 項目設定・日付項目のデフォルト値まわり複数不具合 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1726
* [修正] #1727 未翻訳ラベル露出（ドキュメント移動モーダル / Inventory系PDFエクスポート） by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1728
* [修正] #1729 Inventory系インポート スキップ件数と詳細行数の不一致 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1730
* [修正] #1731 メールアドレスにアポストロフィ「'」を含む場合の送信・本文空時のFatal error by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1732
* [修正] #1731 招待者ユーザーのメールアドレスにアポストロフィを含む場合に招待メールが送信されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1733
* [修正] #1734 メールコンバーター LINKアクションで既存レコード検索が常に失敗 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1735
* [修正] #1736 カレンダー活動(Events)のCSVインポートが常に失敗する by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1737
* [修正] #1738 リッチテキストエディタ配下フィールドの必須バリデーションが効かない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1739
* [修正] #1740 週次繰り返し予定で終了日と同週の後方曜日が生成されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1741
* [修正] #1742 リスト作成モーダル バリデーションツールチップがヘッダーに埋もれる by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1743
* [修正] #1746 チケット概要「さらに表示」押下で活動一覧が全消失 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1747
* [修正] #1744 個人設定 多要素認証リスト モバイル表示 列重なり解消 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1745
* [修正] #1748 概要画面 活動一覧が非管理者ユーザーで0件になるバグ by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1749
* [修正] #1751 クイック作成 事前にメール送信 保存・引継されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1752
* [修正] #1753 クイック作成 ステータス・活動タイプ 必須バリデーション不発 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1754
* [修正] #1755 概要画面 関連タブ件数バッジ非表示 (Emails権限クエリ TypeError修正) by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1756
* [修正] #1757 クイック作成 uitype=10 入力欄開始位置ずれ by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1758

## New Contributors
* @chukkoo made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1596
* @Maromii made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1584

**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v8.0.2...v8.0.3


# F-RevoCRM8.0.2
## アップグレード方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - WebComponentsをビルドしてください
   ```bash
   cd assets/react-web-components
   npm install
   npm run build
   ```
 - 以下のURLにアクセスし、マイグレーションを実施してください。
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

## What's Changed
* #1059で修正された内容が巻き戻ってしまっていたため、再修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1605
* 空で入ってきたときにimplodeでエラーがでていたのを修正 by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1589
* #1614 同一ユーザーのインポートで古いキューを実行してしまう問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1643
* #1637 マイグレーション時にロゴファイルをpublic/logo/配下へ移動 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1642

**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v8.0.1...v8.0.2

# F-RevoCRM8.0.1
## アップグレード方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - WebComponentsをビルドしてください
   ```bash
   cd assets/react-web-components
   npm install
   npm run build
   ```
 - 以下のURLにアクセスし、マイグレーションを実施してください。
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。


## What's Changed
* クイック作成における担当項目が英語表示の際に選択肢が表示されない不具合の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1494
* fix: #1479 4KディスプレイでトグルスイッチがUI崩れを起こす対応 by @KokiAdachi0213 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1499
* pdfjsのバージョンアップ対応 by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1539
* Req/1503 CKEditorを使わず、JoditEditorを使ったリッチテキストエディターの実装 by @KokiAdachi0213 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1590
* fix: #1582 ReleaseからDLした際にtabdata.php/parent_tabdata.phpが無くインストールエラーに… by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1587
* Feat/1585 passkey auto popup by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1586
* v8.0.0時に混入した複数のバグの修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1598
* fix/1568 iOS SafariでQuickCreateモーダルのフッターがブラウザ下部バーに被る問題を修正 by @KokiAdachi0213 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1593
* カレンダーにおいて活動の複製時、開始・終了時刻の選択肢がカレンダー設定の内容に応じた選択肢となっていない問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1599
* Fix/1563カレンダー招待者検索でキーボード選択できない問題の修正 by @kkouta in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1583
* カレンダー一覧画面のモバイル表示を調整 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1601

## New Contributors
* @KokiAdachi0213 made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1499

**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v8.0.0...v8.0.1

# F-RevoCRM8.0.0
## アップグレード方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - WebComponentsをビルドしてください
   ```bash
   cd assets/react-web-components
   npm install
   npm run build
   ```
 - 以下のURLにアクセスし、マイグレーションを実施してください。
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

## 破壊的変更
* **ドキュメントルートの変更**: `/public`配下がドキュメントルートとなりました
  - ルートの`.htaccess`で自動リダイレクトするため、既存URLでのアクセスは引き続き可能です
* **PHP要件の変更**: PHP 8.3を推奨環境としました
* **MySQL要件の変更**: MySQL 8.0/8.4(LTS)を推奨環境としました

## What's Changed
* Fix #1313 二要素認証周りの文言を調整 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1314
* #1315 二要素認証に関するシステム変数の備考を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1316
* 1323　現在のページをエクスポートした際にダウンロードが完了しない不具合を修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1325
* #1326 マイグレーションスクリプトの登録方法変更 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1329
* 1170　「連絡除外」の項目名を「連絡不可」に変更 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1327
* #1222　クイック入力の日報アイコンの乱れを修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1322
* 1187 datePickerが見切れる不具合を修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1328
* #1337 カレンダーモジュールの一覧画面において、Enterキーによる検索が正常に動作していない問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1338
* マイグレーション機能の強化 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1346
* #1186 システム管理者が他ユーザーのカレンダー設定を変更できるよう対応 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1332
* #1335 WebフォームからPOSTを受け取るとFatal Errorが発生する by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1336
* #1161 Skype項目の新規追加を不可にする対応 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1341
* #1259 ユーザー削除時、一度キャンセルすると再表示できないバグの修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1344
* #1347 FPLoginレイアウト乱れ修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1348
* #1317 PHPのDockerfileがBuildできない不具合の修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1318
* /public 以下をドキュメントルートとしたディレクトリ構成に変更 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1352
* /public配下に移動した/layouts/v7/skins配下の削除及び/layoutsに.htaccessの設定 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1354
* #1355 パーセント項目の表示修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1360
* #864 参加者なら他者の活動も削除できる対応 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1359
* #1351 カレンダー一覧レイアウト修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1357
* Fix #1369 共有カレンダーにおいて他者の活動を削除した際、権限チェックで弾かれた場合に「成功」と表示される問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1370
* fixed #1365 レポート出力時のExcelの拡張子がxlsなのでxlsx形式で保存されるように修正 by @wakamatsu-akira in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1366
* #1361 ダッシュボードのウィジェットにIFrameを追加する(再プルリク) by @kkouta in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1362
* #1288 リスト作成時の抽出条件の選択肢整理 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1356
* #1376 ログイン画面エラーメッセージの修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1377
* fix: 1379 接頭子→接頭辞に翻訳変更 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1380
* #1269　メール送信モーダルのモジュール検索ボタンが機能修正 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1382
* #1401 関連先レコードが削除されている場合のメッセージ by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1402
* #1388 ユーザー永久削除時に関連する MFA 情報も全て削除するよう対応 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1393
* fix:1375 ログイン履歴にpassword, totp, passkeyのどれで認証したかを記録するように修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1378
* #418 #417 項目編集一覧画面で横2幅取るような項目の場合は、表示と一致するように修正（再PR版） by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1403
* Importにて存在しないPicklistがImportされた場合、エラーで保存しないようにする。（805の再PR版） by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1406
* クイック作成メニューのレイアウトが崩れる不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1242
* #1384 チケットの関連リストに資産・レンタル管理が重複表示を修正 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1395
* #1367 カレンダー一覧でmodnavが消える不具合の修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1368
* #628 カレンダー複製時に終了時間が変更されないようにする修正 #647 をマージ可能な状態に修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1405
* #1231 全検索を使ってリードを出すとき、Convertedされたレコードが正しく紐づかず、表示されるべきレコードが不適格になる不具合の修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1232
* #776 活動の参加者登録の際にSQLエラーが発生しないように修正 by @junmt in https://github.com/thinkingreed-inc/F-RevoCRM/pull/777
* #1331 Calendar/Activity.phpのnull値チェックを追加し、エラーハンドリングを改善 by @yokoyamtr in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1334
* #1253 ユーザー名の変更時にユーザー登録時にない文字制限がある問題の修正 by @kkouta in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1364
* #725 Rssの翻訳漏れの修正 by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/760
* レポート出力画面でHeaderを固定するように修正（982修正PR） by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1408
* #1387 管理者(ID =1)を削除不可対応 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1394
* 日報モジュールにおいてインポートができない問題を修正 by @kkouta in https://github.com/thinkingreed-inc/F-RevoCRM/pull/782
* #738 「項目の値の更新」のチェックボックスの表示の修正 #756 をマージ可能な状態に修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1407
* #726 関連項目として価格表を設定できない不具合を修正 by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/814
* /public 以下をドキュメントルートとしたディレクトリ構成に変更した際の追加対応 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1409
* fix #1226 テンプレート内で利用するphpの関数などを事前に登録するように修正 by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1404
* #721 メニュー設定の翻訳漏れの修正 by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/761
* #751 画面左上のモジュール表示がずれている #752 をマージ可能な状態に修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1410
* #722 ワークフローのアクションを追加する際の翻訳漏れを修正 by @MiyamotoKoki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/788
* #614 項目設定で必須の付け外しをした際、*の付与位置がずれる by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/619
* #1001 タグの動作が統一されていない不具合の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1411
* 画面上からご担当者様が保存できない不具合の修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1412
* .claudeを除外 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1413
* #718 ブックマークの一覧画面の翻訳漏れの修正 by @MiyamotoKoki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/785
* [不具合]カレンダー種別でプロジェクトを表示すると、読み込み後に英語表記になる #607 by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/608
* fix #1416 [不具合]カレンダー　終日でない活動をドラックアンドドロップで終日の領域に移動させると「この活動を編集する権限がありま… by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1417
* fix #190 スマホサイズ画面でユーザー詳細画面でアイコンが隠れる不具合の修正 by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1414
* #1101 編集ページに編集不可項目を表示する機能を実装 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1418
* 受注モジュールの周期（繰り返し請求情報）項目の選択肢に「半期」が初期追加されるように修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1122
* 活動周期の文言修正 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1078
* #810 PDFテンプレートのリスト画面でドロップダウンが消えない不具合の修正 by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/812
* fiexd #121 活動の招待メールに添付されるiCalendarファイルのTIMEZONEをUTCからAsia/Tokyoに修正 by @hideosugimoto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/516
* #561 スマホでカレンダーを表示した際に、日表示になるように修正 #563 をマージ可能な状態に修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1420
* Emailに複数ファイルを添付できない不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1296
* 複数の脆弱性対応の実施 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1421
* ユーザーインポート時の「役割」項目は、$default_languageの翻訳後名称を使って翻訳後の文字列と当てるように修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1427
* #1423 マイグレーションシステムの改修 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1426
* Fix/actions jira endpoint by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1432
* bootstrapのバージョンアップにより一部動作不良が起こっていた箇所を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1428
* インポートの項目設定時に最初の項目名の自動選択がされない不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1307
* #1180 チケットモジュールでリストを作成する際に「顧客企業名」でフィルタをかけようとするとエラーが出る問題の修正 by @kkouta in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1363
* #1383 モジュール権限無効をアクション権限有効より優先する by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1396
* #783 受注で入力不可であるべき項目を入力不可になるよう修正 by @hideosugimoto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1415
* Req/1193 calendar remember feed selection by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1434
* イベント（カレンダー）に「共有メモ」項目を追加しました。 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1436
* ポップオーバー画面仕様変更 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1442
* ログイン失敗でロックにかかる仕組みを、MFA関係じゃない場合でも起こせるように修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1373
* 他人の作成した活動を変更する際に確認メッセージを出す（1084の再PR） by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1419
* #1371リストで関連項目検索ボタン機能を修正 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1391
* #1333 vtiger_tabのnameを文字数増加 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1386
* #1282  修正 方法変更 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1444
* #1397  多要素認証の記憶機能追加 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1398
* fix #1207 カレンダー一括削除で参加者予定の親子レコード同時削除時にエラーが発生する問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1446
* #1157 更新履歴に削除と復元の情報を表示するように変更 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1447
* クイック作成及びアプリメニューのUI改善 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1440
* fix #1142 スケジュール表示制御修正 by @chinseika in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1433
* 複数のセキュリティ関係の更新 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1445
* #1285 初期設定されている一部のワークフローが編集時にエラーとなっている問題の対応 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1443
* インポート改善タスクリスト by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1303
* #1448 インストール画面Step3にてボタン操作が効かない不具合の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1451
* 活動のクイック作成から詳細入力画面に遷移した際のURLと一覧画面から活動の詳細入力を開いた際のURLが異なる by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1454
* 活動の編集画面において、繰り返しか否かの判定がYes/Noで判定されているが、翻訳がかかった値と比較が行われてしまっている問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1455
* 活動のクイック作成における複数の問題の対応 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1457
* 見積＞ドキュメント関連のPDFプレビューがNotFoundとなる問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1458
* 複数のセキュリティ関係の更新時に発生した問題を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1459
* カレンダーのご担当者様名検索時、関連項目が設定されていると使用されるSQLがエラーとなっていた問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1465
* 複数選択肢項目を削除しようとすると削除途中でエラーとなり、削除できない問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1470
* v8.0.0向け動作確認で見つかった複数の問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1472
* fix #1453 レポートの関連モジュールとして、複数選択かつカレンダーを含めると、レポートが正常に表示されない by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1467
* #1464 検索窓の選択肢が重複しないように修正 by @SatoshiHappy in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1468
* 活動の開始時刻・終了時刻の選択肢に表示する内容を活動タイプによって動的に変更する機能を共有カレンダーにも適用 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1473
* bootstrap更新により、Inventory関連の割引額、タグ編集のpopoverが動作しなくなっている問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1476
* fix #1463 カレンダーの複製を行うと、複製元の活動を編集してしまう問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1478
* 脆弱性対応のためのjquery-uiのアップデート by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1477
* WebComponents版QuickCreateで他者活動編集時の確認ダイアログを追加 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1480
* v8.0.0向け動作確認で見つかった複数の問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1483
* モバイルiOS使用時、クイック作成メニューを開くとアプリアイコンもz-indexの問題で被ってしまう問題の修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1484
* リスト追加時、リストの共有にチェック＞共有ユーザーの選択欄が、一部モバイルでフッターにかぶって選択不能となる問題の対応 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1485
* クイック作成メニュー内をクリックしてもメニューが閉じないように修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1488
* Webcomponents版クイック作成の各項目のカスタムバリデーション追加、他 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1490
* v8.0.0向けアップデート by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1495

## New Contributors
* @SatoshiHappy made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1325
* @wakamatsu-akira made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1366
* @chinseika made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1382
* @yokoyamtr made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1334

**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v7.4.2...v8.0.0

# F-RevoCRM7.4.2
## パッチ適用方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - `composer install` を実行してください
 - 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

## What's Changed
* #1133 レポートのPHP8対応漏れ修正 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1163
* #1164 レポートの新規登録の二度押し防止対応 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1165
* thinkingreed-inc#1167 レポート一覧で一括削除できないバグの修正 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1168
* select2の実装変更によりバリデーションが効かない不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1172
* ドキュメントモジュールの一覧から検索を行うと勝手に無効化される不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1174
* 関連している活動に重複したユーザーで活動の登録が行われないように修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1175
* thinkingreed-inc#1144 カレンダー更新時に活動が重複登録されてしまうため、共有IDと登録者の組み合わせが重複してる場合… by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1154
* 日付項目の値を実行条件にしたワークフローで設定した条件と異なる状況で実行される不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1179
* 共有カレンダーにてユーザーリストの表示が崩れる不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1149
* #1162 共有カレンダーにて、特殊文字が含まれているユーザー名が正しく表示されない不具合の修正 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1177
* 開始日と終了日を1週間近く跨いだ場合に予定が表示されない不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1182
* #1201 PDFテンプレートに通貨が表示されないバグの修正 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1202
* #1203 項目の新規作成でデフォルト値に不要な半角スペースを設定させない by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1204
* 月表示の際に1日の予定を全件表示できるようにする修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1208
* カレンダーの月表示で終了時刻が表示されるように修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1209
* #1189 falsyな値が渡ってくる可能性を考慮した実装に変更 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1211
* 複数選択の値をメール送信ワークフローに使用するとFatalErrorが発生する不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1199
* #1212 プロジェクト関連タブからプロジェクトタスクの作成が開けない不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1213
* 関連タブから発注レコードの追加ができない不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1215
* #871 Chromeをヘッドレスモードで動かすDockerfileのubuntu24.04対応 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1216
* #907 google-chromeのdeprecatedなオプションを変更 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1217
* カレンダーに活動の最終更新者を表示するように修正 by @taishoiwamoto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1220
* #1219 一括編集でバリデーションが効くように修正 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1233
* レコードの抽出条件を設定したリストを開いた際にFatalErrorが発生する場合がある 不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1235
* 選択肢の連動設定を行うと選択肢の順番が入れ替わる場合がある不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1240
* #1244 関連モジュールの値を利用して表現式のワークフローを動作させるとFatalErrorが発生する不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1245
* フォントファミリーをヒラギノ＞Noto＞メイリオ＞MSゴシックとなるように修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1246
* #1225 ごみ箱削除時に関係のないレコードが消える不具合を修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1247
* #1250 [不具合]既存のリストを編集時「項目と並び順の選択」が必須項目が勝手に後ろに移動する by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1251
* 活動の期間の重複を検出する機能の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1249
* thinkingreed-inc#1228 項目設定で設定したデフォルト値「0」が編集画面でセットされない不具合修正 by @sei-sato-5069 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1230
* #1159 ユーザーのプロフィール画像が保存できない不具合の修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1160
* 一覧画面にて関連項目のtd要素にマウスホバーするとaタグなどが入った状態のtitle属性が表示されないようにする修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1151
* 大量のレコードを Export するとメモリを食いつぶし OS ごとフリーズしてしまう不具合の修正 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1145
* Fix #883 空白項目の追加 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1262
* Feature/#1258 complete english translation by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1261
* font問題でスクロールバーが表示される環境があるため、修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1264
* thinkingreed-inc#1258 login.tplのvtranslate部分の不具合を修正 by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1265
* 請求書が正常にPDFエクスポートできない不具合の修正 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1060
* #886 活動のクイック操作ボタンの判定を調整 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1059
* PDFテンプレートで原価項目が出力されない問題の修正 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1058
* #1054 ドキュメント添付の際、ドキュメントレコードは作成されるがファイルアップロードが出来ない問題の対応 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1055
* 役割の並び順が不定である不具合の修正 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1045
* #1038 項目設定画面において「必須」などをクイック変更した場合にデフォルト値が消える問題などの対応 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1039
* thinkingreed-inc#1258 PDFテンプレート内に初期データを入れる際vtranslateをかけるように修正。 by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1266
* #1016 [要望]レポート：項目でない関連付けが行われているものを紐づけると遅くなっている by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1019
* #673 リストのソート条件に誤った形式を入力するとそのリストが見れなくなる箇所の修正 by @K-Haruto in https://github.com/thinkingreed-inc/F-RevoCRM/pull/996
* レポートにて関連の参照先を選択できるように修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1267
* fixed #931 [不具合]レポート：ドキュメントを主モジュールにして作成した場合、関連モジュールを選択しても関連モジュールのデータが… by @amino1205 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/932
* カレンダーリストに「ステータス」が2列表示できてしまう不具合の修正 by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/926
* カレンダーのリストにて「ステータス」でソートをかけたまま「ステータス」を非表示にするとレコードが表示されない by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/925
* カレンダーリスト画面でステータス項目によりソートを行うとレコードが1件も表示されない by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/924
* #682 キーボード入力を有効に戻す修正 by @kkouta in https://github.com/thinkingreed-inc/F-RevoCRM/pull/846
* #658 ワークフローの誕生日の「範囲」を入力ができるように修正 by @kkouta in https://github.com/thinkingreed-inc/F-RevoCRM/pull/682
* #844 レポートの共有相手を「役職と部下」から選択したとき、閲覧時にエラーが発生しないように修正 by @kento-yn in https://github.com/thinkingreed-inc/F-RevoCRM/pull/845
* #816 ユーザー画像が一部表示されない不具合を修正 by @MiyamotoKoki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/820
* #1268 翻訳漏れの対応 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1270
* CalendarのICSエクスポートでエラー落ちする不具合の修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1271
* #1272 翻訳の追加対応 by @sanototsuka in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1273
* #1274 Feature/add own activity for workflow by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1275
* Fix #1276 PullRequestのテンプレートに日英翻訳対応についてのチェックリストを追加 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1277
* fix #1278 cronタスクが同時実行されないように修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1283
* #1286 [要望]システム変数モジュールの追加 by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1289
* 活動の重複検出アラートのメッセージに表示「非公開」設定が適用されない by @Ryon1211 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1292
* #1298 ロール名が一部でKEY表示されてしまっている不具合を修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1299
* rss取得処理で、Timeoutを設定するように修正 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1294
* ラベル検索のSQL生成に問題があったため対応 by @Remicck in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1281
* Fix #1300 パンくずリストの挙動を修正 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1301
* Fix #1196 共有カレンダー上にTODOを表示できる機能を追加 by @hasesho28 in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1297
* #1287 多要素認証 by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1305
* #1287 多要素認証のPHP7.4対応 by @KashiwakuraKazuki in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1309

## New Contributors
* @KashiwakuraKazuki made their first contribution in https://github.com/thinkingreed-inc/F-RevoCRM/pull/1154

**Full Changelog**: https://github.com/thinkingreed-inc/F-RevoCRM/compare/v7.4.1...v7.4.2

# F-RevoCRM7.4.1
## パッチ適用方法
 - ファイル、DBのバックアップを確実に取得してください
 - 差分ファイルを上書き更新してください
 - 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`
※ドメインやディレクトリはお使いのF-RevoCRMに合わせてください。

* 機能改善
  - #800 [要望]一覧画面で表示される関連項目のtooltipの表記を項目名ではなくデータの詳細を表記してほしい
  - #870 [要望]一覧表示のテーブルを今時の使いやすいものにしてほしい
  - #906 [要望]チケットのクイック作成時に詳細内容を入力する際、改行コードを入れなくても改行できるようにしてほしい
  - #942 [要望]ドキュメントファイルアップロードにおいて、外部サイトのファイルURL指定時、入力欄で255文字以上入力できるようにしてほしい
  - #963 [要望]ワークフローなどでメール通知をしたものが、顧客企業モジュールの「概要」タブ活動の欄で HTMLタグが表示されるのでタグを除外してほしい。
  - #988 [要望]ログイン履歴にログインエラーとポータルのログイン履歴を持つようにしたい
  - #997 [要望]個人カレンダーに表示する他モジュールを全員分出したい
  - #1010 [要望]日報のリストで「提出先」を「自分」に指定できるようにしたい
  - #1028 [要望]一覧画面の列幅可変機能が使いづらい
  - #1050 [要望]カレンダーの表示が遅い
  - #1092 [要望]カレンダーで活動をマウスオーバーした時に、作成者を表示させるように修正
  - #1125 [要望]モジュールの一覧画面から、レコードの複製ができるようにしてほしい。
  - #1143 [要望]複数選択が可能な項目で選択する度に選択肢の位置が最初に戻らないようにしてほしい

* 不具合修正
  - #564 [不具合]カレンダー画面にてTODOを編集した場合でも「レコードを作成しました」のメッセージが表示される
  - #644 [不具合]スケジュールワークフローの設定最大数を最初から設定したい。
  - #712 [不具合]マージインポートをすると、重複するレコードが自動で削除されてしまう
  - #881 [不具合]Androidで検索ができない
  - #905 [不具合]ブックマークの一覧画面から削除が実施できない
  - #933 [不具合]一覧画面上でのダブルクリック編集時にチェックボックス項目について既存の値が「はい」だったとしても「いいえ」として編集状態になる。
  - #954 [不具合]項目設定でカレンダー、活動がモジュール一覧から出てこなくなった
  - #958 [不具合]複数のプロファイルを役割に付けた際に「操作」の権限が無効にできないケースがある
  - #968 [不具合]資産・レンタル管理を新規作成するとFatal Errorが発生する
  - #980 [不具合]リードの電話番号（予備）の形式がメールアドレス
  - #983 [不具合]PDFテンプレートモジュールにモジュール無効化やプロファイル設定で制限をかけてもアクセスができる
  - #987 [不具合]Contactsモジュールに住所項目を持っていない場合でもAccountsの住所を上書きするかのダイアログが表示される
  - #994 [不具合]ToDoを日またぎで登録した際にカレンダーで最終日が表示されない
  - #999 [不具合]個人カレンダーのカレンダー種別の設定がPHP8対応されていない
  - #1003 [不具合]カレンダーで月をまたいで3か月以上の終日活動を登録すると、3か月先からカレンダーに活動が表示されない
  - #1006 [不具合]レポートのCSVエクスポートにてInternalServerErrorが発生する
  - #1008 [不具合]レポート 明細のあるモジュールと明細の元となるモジュールを関連モジュールにすると余計に結合される
  - #1012 [不具合]ワークフロー 定期的に実行 を使用する際に 日付項目に対して 空ではない 条件を指定すると正しく動作しない
  - #1015 [不具合]ディスプレイサイズが推奨の解像度の範囲内にも関わらず文字が見切れる
  - #1021 [不具合]クイック作成から詳細の画面に遷移する際にエラーになることがある
  - #1024 [不具合]一覧画面において?（半角ハテナ）を検索するとSQLエラーが発生する
  - #1026 [不具合]チケットの項目「解決方法」の更新ができない
  - #1031 [不具合]ドキュメントモジュールより、Tableを使って入力・登録すると、登録した表が上下に重複して表示される。 なおかつ、最後に 「/>」が表示される。
  - #1033 [不具合]ユーザー情報の項目「メールの署名」が更新できない
  - #1042 繰り返しスケジュールを保存すると、エラーになる不具合の修正
  - #1046 [不具合]クイック作成→詳細入力時に複数選択項目の値が引き継がれない
  - #1052 [不具合]追加されたモジュールにて主要項目が一つも設定されていない場合Fatal errorが発生する
  - #1056 [不具合]PHP8で関連レコードを登録した後にエラーが発生する
  - #1063 [不具合]顧客企業の活動一覧にデータが表示されない
  - #1066 [不具合]ユーザーにフォローされているデータを編集できない
  - #1071 [不具合]モジュールに一つも「主要項目」が存在しないと概要表示でエラーが出る。
  - #1073 [不具合]活動のクイック作成の「参加者」が太字になっていない
  - #1075 [不具合]活動のクイック作成の参加者をセット後、詳細入力に遷移すると参加者が消える
  - #1080 [不具合]案件の概要の活動の仕様改善
  - #1082 [不具合]活動の参加者がマウスオーバーで表示されない
  - #1085 [不具合]PHP8の環境でパスワードの再設定ができない
  - #1087 [不具合]リストでドキュメントのフォルダを条件に指定すると動かない
  - #1091 [不具合]重複の検出後に出てくるリストの一番上の「マージ」ボタンの判定がおかしい
  - #1093 [不具合]REST APIが、PHP 8以上の環境で正常に動作しない
  - #1095 [不具合]cronによるスケジュールインポートでスキップ等が発生すると、スケジュールインポートが完了しない
  - #1106 [不具合]共有リストをデフォルト表示できない
  - #1108 [不具合]ダッシュボードでリードのウィジェットが正しく動作していない
  - #1110 [不具合]リードの昇格ができなくなっている
  - #1112 [不具合]ユーザーの並び替えなどで応答がなくなる
  - #1115 [不具合]リードのウィジェットで条件を指定するとデータが表示されない
  - #1117 [不具合]一覧画面でEnterによる検索実行結果が正しくない
  - #1120 [不具合]ウィジェット関係のSQLが劣化し、正常に表示されないものが存在する
  - #1123 [不具合]ウィジェットの削除・更新ボタンの表示が重なっている
  - #1127 [不具合]活動保存時にICSファイルを生成する処理を通るとエラー落ちする
  - #1134 [不具合]一覧画面でスクロールを行うとヘッダーの項目名部分と検索ボックス部分の隙間からスクロールしたコンテンツが見える。
  - #1136 [不具合]並び替えのためのリストの表示順が保持されない
  - #1140 [不具合] ユーザーの作成/更新時に user_priviileges を2回作成する

* 翻訳修正
  - #719 [翻訳]レポート画面の翻訳漏れ

## Contributors
Thank you for contributing!
<div>
<a href="https://github.com/amino1205"><img src="https://github.com/amino1205.png" title="amino1205" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/hasesho28"><img src="https://github.com/hasesho28.png" title="hasesho28" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/junmt"><img src="https://github.com/junmt.png" title="junmt" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kento-yn"><img src="https://github.com/kento-yn.png" title="kento-yn" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kkouta"><img src="https://github.com/kkouta.png" title="kkouta" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/K-Haruto"><img src="https://github.com/K-Haruto.png" title="K-Haruto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/MiyamotoKoki"><img src="https://github.com/MiyamotoKoki.png" title="MiyamotoKoki" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Remicck"><img src="https://github.com/Remicck.png" title="Remicck" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Ryon1211"><img src="https://github.com/Ryon1211.png" title="Ryon1211" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/sanototsuka"><img src="https://github.com/sanototsuka.png" title="sanototsuka" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/sei-sato-5069"><img src="https://github.com/sei-sato-5069.png" title="sei-sato-5069" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/taishoiwamoto"><img src="https://github.com/taishoiwamoto.png" title="taishoiwamoto" width="40" height="40" style="border-radius: 50%;"></a>
</div>

# F-RevoCRM7.4.0
## パッチ適用方法
- ファイル、DBのバックアップを確実に取得してください
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

* 機能改善
  - #872 [要望]共有カレンダーの全チェックON/OFF機能の追加
  - #897 [要望]関連のコメントを開いた際に子コメント全てが表示された状態にしてほしい
  - #570 [要望]同名のレポートが存在した場合の警告文を変更
  - #887 [要望]適格請求書のテンプレートを追加
  - #892 [要望]日報モジュールの概要画面の「活動」部分が読みづらい
  - #856 [要望]PHP8.x対応

* 不具合修正
  - #894 [不具合]子コメントのついた親コメントを削除すると、コメント件数がおかしくなる箇所の修正
  - #591 [不具合]活動のインポートでの不具合を修正
  - #728 [不具合]作成するタグが他タグと同名でも、別IDになるように修正
  - #489 [不具合]一部罫線のスタイルの崩れを修正
  - #877 [不具合]プロファイルの権限は「複製」の作成を制御するものではなく、「重複の検出」を制御するための権限であるため、翻訳を修正
  - #878 [不具合]ユーザー名の変更モーダルの「新しいユーザー名」にinputElementクラスが当たっていなかったので追加
  - #879 [不具合]選択肢の入力画面で空にも関わらず「オプションの選択」になるケースがある

## Contributors
Thank you for contributing!
<div>
<a href="https://github.com/K-Haruto"><img src="https://github.com/K-Haruto.png" title="K-Haruto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kkouta"><img src="https://github.com/kkouta.png" title="kkouta" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kento-yn"><img src="https://github.com/kento-yn.png" title="kento-yn" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Remicck"><img src="https://github.com/Remicck.png" title="Remicck" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Ryon1211"><img src="https://github.com/Ryon1211.png" title="Ryon1211" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/junmt"><img src="https://github.com/junmt.png" title="junmt" width="40" height="40" style="border-radius: 50%;"></a>
</div>

# F-RevoCRM7.3.9
## パッチ適用方法
- ファイル、DBのバックアップを確実に取得してください
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

* 機能改善
  - #847 [要望]リストで数値を範囲検索できるようにしてほしい
  - #742 [要望]カレンダー上の予定から、顧客企業などの関連リンクに飛べる機能を追加
  - #767 [要望]翻訳がかかっている選択肢項目のエクスポート、インポートについての修正
  - #766 [要望]活動モジュール項目の並べ替えができるように修正
  - #743 [要望]カレンダーをドラッグで指定した範囲の予定を作成できる機能を追加
* 不具合修正
  - #873 [不具合]コマンドインジェクションの脆弱性
  - #874 [不具合]ラベル項目に対するXSSの脆弱性
  - #774 [不具合]日またぎの終日の活動の期間が計算されていない問題を修正
  - #574 [不具合]共有カレンダーにて、予定をマウス移動すると非表示にしていたユーザーの予定も表示される
  - #549 [不具合]共有カレンダーにて、現在のログインユーザーの予定が参加者の予定と一緒に移動しない
  - #325 [不具合]カレンダーのスケジュール削除時に共同参加者も削除するように修正
  - #854 [不具合]参照フィールドを編集した際に送信されるメールにて編集後の値が表示されるように修正
  - #854 [不具合]メールタイトルの日本語翻訳を修正
  - #840 [不具合]閲覧権限のないレポートを非表示にするように修正
  - #829 [不具合]レポートの保存ボタンが表示されるように修正
  - #835 [不具合]見積の新規作成画面にて控除された税金のキャンセルが効くように修正
  - #826 [不具合]ダッシュボードのセールスファネルのグラフの数値がずれている問題を修正
  - #793 [不具合]選択肢エディタで色を設定すると項目名が英語になる不具合を修正
  - #539 [不具合]繰り返し予定の担当者を変更時、「以降の～」「全て」を選択すると一日だけ変更前・変更後の担当者が参加者に残る
  - #610 [不具合]契約からチケットへ関連のラベル名修正
  - #744 [不具合]マイグループのチェックボックスが変化しないよう修正
  - #746 [不具合]活動を作成している途中で活動タイプを変更しても終了側の日付が変更されないように修正
  - #894 [不具合]子コメントのついた親コメントを削除すると、コメント件数がおかしくなる箇所の修正

* その他
  - Readmeに「.htaccess」に関する注意書きを追記

## Contributors
Thank you for contributing!
<div>
<a href="https://github.com/K-Haruto"><img src="https://github.com/K-Haruto.png" title="K-Haruto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kkouta"><img src="https://github.com/kkouta.png" title="kkouta" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/pavish69"><img src="https://github.com/pavish69.png" title="pavish69" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kento-yn"><img src="https://github.com/kento-yn.png" title="kento-yn" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Remicck"><img src="https://github.com/Remicck.png" title="Remicck" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Sota-Miyamoto"><img src="https://github.com/Sota-Miyamoto.png" title="Sota-Miyamoto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/junmt"><img src="https://github.com/junmt.png" title="junmt" width="40" height="40" style="border-radius: 50%;"></a>
</div>

# F-RevoCRM7.3.8
## パッチ適用方法
- ファイル、DBのバックアップを確実に取得してください
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

* 機能改善
  - #830 [要望]リストが自動で共有されてしまい、大きい組織で使いづらい
* 不具合修正
  - #838 [不具合]php Dockerイメージ作成時 pecl install xdebugにてエラーとなる件の対処
* その他
  - Readmeに公式サイトへのURLを追加
  - インストール時のアンケートに利用用途とプライバシーポリシーのリンクを追加

## Contributors
Thank you for contributing!

<a href="https://github.com/kazuihitoshi"><img src="https://github.com/kazuihitoshi.png" title="kazuihitoshi" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kento-yn"><img src="https://github.com/kento-yn.png" title="pavish69" width="40" height="40" style="border-radius: 50%;"></a>

# F-RevoCRM7.3.7
## パッチ適用方法
- ファイル、DBのバックアップを確実に取得してください
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

* 機能改善
  - #694 [要望]レポートの副モジュールに関連項目で紐づくモジュールを選択できるように拡張
  - #687 [要望]スケジュールワークフローの実行件数に関するコンフィグが、config.inc.phpにて生成されない
  - #662 [要望]カレンダーのデフォルトの活動周期の文言を統一
  - #620 [要望]消費税計算の標準税率と軽減税率がまざった請求書等を発行できるように改善
  - #536 [要望]顧客担当者概要画面からチケット作成を行った際に、担当者に紐づく顧客企業を自動的に登録されるように改善
  - #453 [要望]画像をアップロードした際にプレビューが表示されるように改善
  - #495 [要望]リスト作成後に項目名を変更した項目もリストの編集・複製時に引き継がれるように改善
  - #354 [要望]TODOとプロジェクトタスクを、カレンダー上のポップアップから完了にできるように改善
  - #319 [要望]生年月日を入力することにより、現在の年齢を表示できるように改善
  - #280 [要望]TODO管理のユーザ選択で候補の一番上に自分自身を表示するように改善
  - #92 [要望]Webフォームの「フォームを表示する」の表示を改善
  - #70 [要望]日付の項目を作成する際、デフォルト値にその日の日付を設定できるように改善
  - #692 [要望]タグの所有者をわかるように修正
  - #558 [要望]WebAPIの最大取得件数を増加
  - #556 [要望]レポートの項目選択の最大数を拡張
  - #555 [要望]レポートの副モジュールの最大選択数を拡張
  - #512 [要望]活動を作成するワークフローを設定する際に該当モジュール項目の内容を反映できるようにしてほしい
* 不具合修正
  - #573 [不具合]ログイントップ画面のでRSS取得処理に失敗してログインできない問題を修正
  - #699 [翻訳]メール作成画面のAddCCとAddBcc
  - #691 [翻訳]レポート作成・編集画面での翻訳漏れ
  - #679 [不具合]活動をワークフローで「値の更新」を行うと、招待者がいる場合にエラーになる問題を修正
  - #678 [不具合]ドキュメントのクイック作成で非表示の項目まで入力できてしまう問題を修正
  - #667 [不具合]一覧画面から複数のユーザーにメール送信を行う画面を開くと、JSエラーが発生して正常に動作しない問題を修正
  - #653 [不具合]関連のユーザーをエクスポートする際、異なるデータがエクスポートされる問題を修正
  - #652 [不具合]参照権限のみのユーザーでCSVエクスポートができない問題を修正
  - #646 [不具合] ワークフローの複数選択肢条件が機能するように修正
  - #632 [不具合]見積・受注・請求モジュールの編集画面上だけ「在庫が不足しています 最大値：0」が消えない問題を修正
  - #631 [不具合]カレンダー画面にて活動のポップアップを表示した際、非公開として登録した予定の内容が表示されている問題を修正
  - #629 [不具合]メールの「クリック数」のカウントが動作するように修正
  - #625 [不具合]消費税が「個別」の請求書を出力すると、値がおかしい問題を修正
  - #609 [不具合]管理者以外のユーザーでログインするとインポートする際に「2 重複レコードの処理方法」で「選択可能な項目」に一覧が表示されるように修正
  - #605 #603 「活動の追加」をする際に「顧客企業」選択後「ご担当者様名」の検索が正常にできない問題の修正
  - #600 [不具合]dockerで環境構築時にdbコンテナのビルドに失敗する問題を修正
  - #597 [不具合]ユーザー一覧画面から「ユーザー名の変更」ができない問題を修正
  - #579 [不具合]カレンダー設定を開いたときに、画面の幅が狭いとカレンダー共有の表示が崩れる問題を修正
  - #578 [不具合]Excelファイルをアップロードした場合、vtiger_notesのfiletypeの桁数が足りていない問題を修正
  - #577 [不具合]PDFテンプレートに画像をコピー＆ペーストで貼り付けると、PDFが出力されない問題を修正
  - #569 [不具合]レポートで画面サイズを小さくすると、表示がずれてしまう問題を修正
  - #565 #538 活動を複製するときにEnterキーを連打すると活動が複数作成される問題を修正
  - #562 [不具合]カスタム項目の関連として「カレンダー」もしくは「活動」を追加するとテキストとして保存される問題を修正
  - #560 [不具合]WebAPI取得されるモジュール名等が文言変更機能を通ってない問題を修正
  - #559 [不具合]WebAPIで非表示の項目の必須入力チェックがされないように修正
  - #552 [不具合]インポートでマージを選択した際に必須入力チェックを外してほしい
  - #551 [不具合]リスト（フィルタ）、レポートの条件で「担当」項目に対して「自分」が設定可能にしてほしい
  - #539 [不具合]日報の概要画面から活動追加すると関連が空になる
  - #527 [不具合]見積の住所情報の関連選択時に出るエラーメッセージの内容が仕様と合っていない
  - #525 [不具合]日報の更新履歴が画面サイズ縮小により見ずらくなる
  - #517 [不具合]ダッシュボードのデフォルトの「案件（ステージ別）」が表示されない
  - #514 [不具合]契約モジュールをAPI経由で作成すると遅い
  - #508 [不具合]活動の担当者を変更すると、参加者に変更前の担当も入ってしまう
  - #507 [不具合]スマートフォンの活動クイック編集画面の表示が崩れてしまう
  - #501 [不具合]カレンダーの繰り返しの日付を選択する画面の翻訳漏れ
  - #492 [不具合]インポート成功時の警告が未翻訳
  - #490 [不具合]文言変更で全モジュール共通の設定を作成すると、リストの内容が翻訳されてしまう
  - #489 [不具合]文言変更の編集・削除を行うとリストのスクロールバーが現れる
  - #486 [不具合]複数選択肢の項目を編集するとデフォルト値が削除される
  - #477 [不具合]vtiger_fieldテーブル内のタイムゾーン、日付形式のデフォルト値が空である
  - #461 [不具合]メニュー設定においてのモジュールアイコンの表示位置がおかしい
  - #459 [不具合]カレンダーのリストビューで一部検索欄のスタイルがおかしい
  - #458 [不具合]メニュー設定における表示バグ
  - #456 [不具合]完了済みTODOの｢次の予定を登録する｣アイコンから新規作成すると｢完了｣状態のTODOが作成される
  - #455 [不具合]画面左上のモジュール表示がずれている
  - #450 [不具合]ワークフローにてTODOとして作成したのにカレンダーと表示される
  - #327 [不具合]チケットページに紐づけられている資産のリストが表示されない
  - #281 [不具合]一括編集にて複数選択肢の編集が反映されない
  - #215 [不具合]リマインダー機能の通知が表示されないケースが多い
  - #195 [不具合]繰り返し予定を詳細入力から編集すると「編集が保存されない可能性がある」と警告される
  - #148 fixed #119 ダッシュボードでレポートのウィジェットを出すと、凡例が外に飛び出してしまう不具合の修正
  - #146 [不具合] Webフォームの一部項目に「×」が表示されない
  - #138 [不具合] 画面幅が狭いときレポート作成画面の表示が崩れる
  - #119 [不具合]レポートで作成したグラフをダッシュボードに表示すると凡例が表示されない
  - #106 [不具合]選択肢項目を開き、選択肢をホバーした時に選択肢の文字が白になる
  - #90 [不具合]元の製造業者名が残ったまま登録されている
* その他
  - PHP5.6を推奨環境から除外（未検証のため）

## Contributors
Thank you for contributing!

<a href="https://github.com/K-Haruto"><img src="https://github.com/K-Haruto.png" title="K-Haruto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kkouta"><img src="https://github.com/kkouta.png" title="kkouta" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/pavish69"><img src="https://github.com/pavish69.png" title="pavish69" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Remicck"><img src="https://github.com/Remicck.png" title="Remicck" width="40" height="40" style="border-radius: 50%;"></a>

## F-RevoCRM7.3.6
### パッチ適用方法
- ファイル、DBのバックアップを確実に取得してください
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`


* 機能改善
  - [#503](https://github.com/thinkingreed-inc/F-RevoCRM/issues/503) [要望]リスト作成時の項目選択で関連モジュール名を表示して欲しい
  - [#424](https://github.com/thinkingreed-inc/F-RevoCRM/issues/424) [要望]カスタムフィールドを追加する上限を設定してほしい
  - [#391](https://github.com/thinkingreed-inc/F-RevoCRM/issues/391) [要望]ポータルの初期パスワードが簡単な英数で生成される
  - [#388](https://github.com/thinkingreed-inc/F-RevoCRM/issues/388) [要望]CHANGELOG.mdを作る
  - [#384](https://github.com/thinkingreed-inc/F-RevoCRM/issues/384) [要望]「すべて」というリストが先頭にならないケースが有る
  - [#373](https://github.com/thinkingreed-inc/F-RevoCRM/issues/373) [要望]契約モジュールのテーブルにprimary keyがない
  - [#371](https://github.com/thinkingreed-inc/F-RevoCRM/issues/371) [要望]マイグレーションでINDEXが効いていないuitype10(関連項目)にINDEXを追加したい
  - [#364](https://github.com/thinkingreed-inc/F-RevoCRM/issues/364) [要望]関連項目を追加した際にINDEXを付与して欲しい
  - [#358](https://github.com/thinkingreed-inc/F-RevoCRM/issues/358) [要望]活動を完了で作成した際、親レコードの最終活動日の更新条件を変えてほしい
  - [#328](https://github.com/thinkingreed-inc/F-RevoCRM/issues/328) [要望]コメント削除機能が欲しい
  - [#315](https://github.com/thinkingreed-inc/F-RevoCRM/issues/315) [要望]項目の並び順変更時の挙動を変えたい
  - [#297](https://github.com/thinkingreed-inc/F-RevoCRM/issues/297) [要望] インポートのマッピングで自動生成番号の項目を選択できるようにしてほしい
  - [#289](https://github.com/thinkingreed-inc/F-RevoCRM/issues/289) [要望]ユーザーの管理項目をシステム設定の画面上から変更できるようにしてほしい
* 不具合修正
  - [#518](https://github.com/thinkingreed-inc/F-RevoCRM/issues/518) [不具合]見積印刷時に下部に線が入ってしまう
  - [#515](https://github.com/thinkingreed-inc/F-RevoCRM/issues/515) [質問]WEBフォームから取り込まれた複数選択肢の区切り記号について
  - [#498](https://github.com/thinkingreed-inc/F-RevoCRM/issues/498) [不具合] 登録/変更画面からuitype10の詳細登録を経由すると入力中のデータが消える
  - [#480](https://github.com/thinkingreed-inc/F-RevoCRM/issues/480) [不具合] 同じファイルを選択した際の警告の翻訳漏れ
  - [#474](https://github.com/thinkingreed-inc/F-RevoCRM/issues/474) [不具合]ユーザーをインポートするとカレンダー設定のタイムゾーンがSamoaになる
  - [#472](https://github.com/thinkingreed-inc/F-RevoCRM/issues/472) [不具合]メールアドレス項目が途中で切れて保存される
  - [#469](https://github.com/thinkingreed-inc/F-RevoCRM/issues/469) [不具合]docker composeからセットアップができない
  - [#452](https://github.com/thinkingreed-inc/F-RevoCRM/issues/452) [不具合]F-RevoCRMのワークフロー機能にて送信されるメールにて、TEXT形式部分のマルチバイト文字が欠落している。
  - [#440](https://github.com/thinkingreed-inc/F-RevoCRM/issues/440) [不具合]概要画面で非公開の活動の「詳細内容」が確認できてしまう
  - [#421](https://github.com/thinkingreed-inc/F-RevoCRM/issues/421) [不具合]タグを複数設定し、データ編集するとタグが増えてしまう
  - [#420](https://github.com/thinkingreed-inc/F-RevoCRM/issues/420) [不具合] タグを設定すると、編集内容が反映されない
  - [#414](https://github.com/thinkingreed-inc/F-RevoCRM/issues/414) [不具合]価格表モジュールに関連フィールドを追加するとレポートが表示されない
  - [#411](https://github.com/thinkingreed-inc/F-RevoCRM/issues/411) [不具合]大文字の拡張子となっているCSVファイルをインポートしようとするとExeptionが発生する
  - [#410](https://github.com/thinkingreed-inc/F-RevoCRM/issues/410) [不具合]送信メールサーバーを設定した際に送られるメールの本文が英語になっている
  - [#404](https://github.com/thinkingreed-inc/F-RevoCRM/issues/404) [不具合]サービスモジュールに関連フィールドを追加するとレポートが表示されない
  - [#401](https://github.com/thinkingreed-inc/F-RevoCRM/issues/401) [不具合]活動のインポート時、管理画面から追加した項目があるとインポートに失敗する
  - [#393](https://github.com/thinkingreed-inc/F-RevoCRM/issues/393) [不具合]カスタム項目「選択肢(単数)」のデフォルト値表示がおかしい
  - [#389](https://github.com/thinkingreed-inc/F-RevoCRM/issues/389) [不具合]一覧画面で一部の区切り線が消える
  - [#387](https://github.com/thinkingreed-inc/F-RevoCRM/issues/387) [不具合]カレンダー上から詳細入力を行ったあとの戻り先が遷移元のカレンダーにならない
  - [#385](https://github.com/thinkingreed-inc/F-RevoCRM/issues/385) [不具合]Contactsのportalをonとした際に送られてくるメールがすべて英語。
  - [#370](https://github.com/thinkingreed-inc/F-RevoCRM/issues/370) [不具合]ワークフロー新規作成・保存後の画面遷移で、フィルタが解除されて「全て　ワークフロー」になってしまう
  - [#363](https://github.com/thinkingreed-inc/F-RevoCRM/issues/363) [不具合]ユーザー一覧の罫線が消えることがある
  - [#362](https://github.com/thinkingreed-inc/F-RevoCRM/issues/362) [不具合]活動のリストにToDoのステータスを表示していないと活動の完了アイコンが次の予定登録アイコンに切り替わらない
  - [#353](https://github.com/thinkingreed-inc/F-RevoCRM/issues/353) [不具合]ドキュメントのリスト表示の翻訳漏れ
  - [#350](https://github.com/thinkingreed-inc/F-RevoCRM/issues/350) [不具合]項目追加時に項目タイプを何回か切り替えると、デフォルト値の表示がおかしくなる
  - [#312](https://github.com/thinkingreed-inc/F-RevoCRM/issues/312) [不具合]ワークフローで値の更新を行う際に、更新先がメールアドレスタイプの際に、フィールド名をrawテキストと認識してしまう
  - [#307](https://github.com/thinkingreed-inc/F-RevoCRM/issues/307) [不具合] カレンダーの詳細編集画面で一部表示が乱れる箇所がある
  - [#287](https://github.com/thinkingreed-inc/F-RevoCRM/issues/287) [不具合] フォーム入力画面にて変更不可のデフォルト値が変更できてしまう
  - [#249](https://github.com/thinkingreed-inc/F-RevoCRM/issues/249) [不具合]案件をエクスポートした際に関連項目（ユーザー）の値が正しくない（ver7.3.3）
  - [#149](https://github.com/thinkingreed-inc/F-RevoCRM/issues/149) [不具合]半角で数字0を入力し保存した場合、編集画面で0の値が表示されずに空となっている。

### Contributors
Thank you for contributing!

<a href="https://github.com/Sota-Miyamoto"><img src="https://github.com/Sota-Miyamoto.png" title="Sota-Miyamoto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/K-Haruto"><img src="https://github.com/K-Haruto.png" title="K-Haruto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/kkouta"><img src="https://github.com/kkouta.png" title="kkouta" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/pavish69"><img src="https://github.com/pavish69.png" title="pavish69" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Remicck"><img src="https://github.com/Remicck.png" title="Remicck" width="40" height="40" style="border-radius: 50%;"></a>

## F-RevoCRM7.3.5.1
前回提供したv7.3.5に不具合がありましたので、一部機能を無効化して不具合を修正しました。  
タグをご利用のお客様はこちらのパッチの適用をお願いします。

### パッチ適用方法
- ファイル、DBのバックアップを確実に取得してください
- 差分ファイルを上書き更新してください

### 主な変更点
- タグが付与されているレコードが保存できない不具合の修正
- revert #285 [不具合]タグのインポートができない

## F-RevoCRM7.3.5
### パッチ適用方法
- ファイル、DBのバックアップを確実に取得してください
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

### 主な変更点

* 機能改善
  - [#346](https://github.com/thinkingreed-inc/F-RevoCRM/issues/346) [要望]通貨項目にマイナス値を入力できるようにしてほしい
  - [#338](https://github.com/thinkingreed-inc/F-RevoCRM/issues/338) [要望]PDFテンプレートによるPDFエクスポートにて、複数レコードで一括エクスポートができるようにしてほしい
  - [#335](https://github.com/thinkingreed-inc/F-RevoCRM/issues/335) [要望]PDFテンプレートモジュールにて、各明細の行番号を表示したい。
  - [#303](https://github.com/thinkingreed-inc/F-RevoCRM/issues/303) [要望]見積もりなどの商品複数追加するUIでの、備考欄の横幅を全体に合わあせて広くする
  - [#285](https://github.com/thinkingreed-inc/F-RevoCRM/issues/285) [不具合]タグのインポートができない
  - [#237](https://github.com/thinkingreed-inc/F-RevoCRM/issues/237) [要望]見積書、発注書などに単位を表示したい
  - [#228](https://github.com/thinkingreed-inc/F-RevoCRM/issues/228) [要望] 概要画面の活動に担当者を表示してほしい

* 不具合
  - [#348](https://github.com/thinkingreed-inc/F-RevoCRM/issues/348) [不具合]顧客企業の概要画面が開くのが遅い
  - [#337](https://github.com/thinkingreed-inc/F-RevoCRM/issues/337) [不具合]文字列項目が多数含まれているモジュールにインポートした場合、インポートに失敗する。
  - [#336](https://github.com/thinkingreed-inc/F-RevoCRM/issues/336) [不具合]WebAPIのQuery処理で受注モジュールの明細行が最終行以外取得できない。
  - [#304](https://github.com/thinkingreed-inc/F-RevoCRM/issues/304) [不具合]タイトルの長いレコードを、別モジュールの関連から表示した際、「詳細」や「×」ボタンが表示されない。
  - [#295](https://github.com/thinkingreed-inc/F-RevoCRM/issues/295) [不具合]詳細画面のアイコンの背景色が消えている
  - [#290](https://github.com/thinkingreed-inc/F-RevoCRM/issues/290) [不具合]ユーザー一覧の”名前とメールアドレス ”の列がズレて表示される
  - [#284](https://github.com/thinkingreed-inc/F-RevoCRM/issues/284) [不具合]パスワード登録、変更の文字数制限が正常に機能していない
  - [#261](https://github.com/thinkingreed-inc/F-RevoCRM/issues/261) [不具合]ワークフローで値を更新すると最終更新者がシステム管理者になる
  - [#238](https://github.com/thinkingreed-inc/F-RevoCRM/issues/238) [不具合]見積書で入力した調整金額がPDF出力すると合計金額に反映されない。
  - [#153](https://github.com/thinkingreed-inc/F-RevoCRM/issues/153) [不具合]ブロック内のテキストエリアしかない場合の表示崩れ
  - [#94](https://github.com/thinkingreed-inc/F-RevoCRM/issues/94) [不具合]私の予定表で「繰り返しの予定の変更/削除」の「×」ボタンを押すと保存できなくなる
  - [#62](https://github.com/thinkingreed-inc/F-RevoCRM/issues/62) [不具合]ユーザー管理のユーザーの画面にて、パスワードの変更等の表示が埋もれている
  - [#381](https://github.com/thinkingreed-inc/F-RevoCRM/issues/381) [不具合]価格表モジュールでレポートを出力する際に、新規作成フィールドを扱うとエラーになる不具合の修正

* 翻訳
  - [#260](https://github.com/thinkingreed-inc/F-RevoCRM/issues/260) [不具合]レポートモジュールにおける日本語翻訳漏れ
  - [#259](https://github.com/thinkingreed-inc/F-RevoCRM/issues/259) [不具合]パスワードを日本語翻訳漏れ
  - [#253](https://github.com/thinkingreed-inc/F-RevoCRM/issues/253) [不具合]グループを作成時の日本語未翻訳箇所
  - [#311](https://github.com/thinkingreed-inc/F-RevoCRM/issues/311) [不具合]他の人がインポート中のときにインポートしようとする時に表示される文言の翻訳漏れ
  - [#203](https://github.com/thinkingreed-inc/F-RevoCRM/issues/203) [不具合]リスト作成時のエラーメッセージが未翻訳
  - [#88](https://github.com/thinkingreed-inc/F-RevoCRM/issues/88) [不具合]日本語と英語が混在した文章がある

* 環境
  - [#323](https://github.com/thinkingreed-inc/F-RevoCRM/issues/323) MySQLのDockerfileにnkfが含まれているため削除

* ドキュメンテーション
  - [#171](https://github.com/thinkingreed-inc/F-RevoCRM/issues/171) [要望]マイグレーションをコマンドライン側から叩きたい
  - [#34](https://github.com/thinkingreed-inc/F-RevoCRM/issues/34) [不具合]getTranslatedString関数だと、LanguageConverterで指定した変換がされない

### Contributors
Thank you for contributing!

<a href="https://github.com/Sota-Miyamoto"><img src="https://github.com/Sota-Miyamoto.png" title="Sota-Miyamoto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/K-Haruto"><img src="https://github.com/K-Haruto.png" title="K-Haruto" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/pavish69"><img src="https://github.com/pavish69.png" title="pavish69" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/junmt"><img src="https://github.com/junmt.png" title="junmt" width="40" height="40" style="border-radius: 50%;"></a>
<a href="https://github.com/Remicck"><img src="https://github.com/Remicck.png" title="Remicck" width="40" height="40" style="border-radius: 50%;"></a>


## F-RevoCRM7.3.4
### パッチ適用方法
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

### 主な変更点

* 機能改善
  - #79 プロジェクトタスク「終了日」のクイック作成をデフォルトで有効にしてほしい
  - #194 プロジェクトの関連>マイルストーンで新規追加する際、プロジェクトを自動セットしてほしい
  - #155 Migration後の画面が英語表示
  - #98 日付条件の翻訳を改善

* 不具合修正
  - #244 見積の「項目の詳細」から送料を設定しても反映されない
  - #234 顧客企業の活動が二重表示されてしまう
  - #220 カスタマーポータルからファイルをダウンロードすると、空のファイルが送られる
  - #216 関連を開くとPHPのエラーが発生する
  - #205 TODO管理において、ユーザ選択およびステータスが保持されない
  - #201 00:00開始の予定を作成しようとすると終日にチェックが入ってしまう
  - #200 カレンダーの設定を12時間表記にすると、週次カレンダー上部の「終日エリア」から予定を作成するときに、終日フラグが入らない
  - #199 リストの複製をすると、項目と並び順の選択に余計な項目が設定される
  - #192 レポートで日付項目に対して「空である」などの条件を指定するとSQLエラーが発生する
  - #183 「ユーザー名の変更」モーダルの新ユーザー名が翻訳されていない
  - #181 「ユーザー名の変更」がパスワードがエラーで保存出来ない
  - #179 関連画面のコメントで編集を行うと改行が削除されたように見える
  - #173 削除した顧客担当者が関連の活動に残る
  - #172 コメントに自身が設定しているサムネイル画像（プロフィール画像）が表示されない
  - #169 作成した見積の合計金額と出力したPDFファイルの合計金額が1円違う
  - #161 システム設定画面でヘッダーが一部ずれる
  - #159 エクスポートした見積PDFの値引き額（貴社特別値引き）に反映されない
  - #130 F-RevoCRM6.Xから7.Xにマイグレーションした後、F-RevoCRM6.Xにて作成していた活動を削除すると、全活動が削除される
  - #123 項目タイプ関連、モジュール活動の項目で参照ボタンを押したら「権限がありません」と表示される。
  - #78 フィルターのデフォルト設定の不具合
  - #67 モジュールの詳細画面にて、コメントのアイコンサイズが小さい
  - #158 画面幅が狭いときドキュメントのアップロードモーダルが崩れる
  - #134 画面幅が狭い際にドキュメントとレポートでヘッダーがずれる
  - #213 ユーザーとユーザで表記ゆれがある

* その他修正
  - typo関連の修正
  - Migration時に実行時間の上限がなくなるように修正
  - #180 コミットメッセージの表記ゆれの改善

## F-RevoCRM7.3.3
### パッチ適用方法
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

### 主な変更点

* 機能改善
  - 選択されているリストの色を、見やすくなるように濃く変更（#139）
  - カレンダー通知用ポップアップの処理速度を改善（#99）
  - Webフォーム参照フィールドの値を、cf_xxx形式で表示するように改善（#91）
  - 関連項目として「ユーザー」を設定できるように改善（#32）
  - 初期インストールされるワークフローのワークフロー名を日本語に変更
  - 初期インストールされるレポートのレポート名を日本語に変更

* 不具合修正
  - カレンダーの招待ユーザーに送付されるicsファイルのタイムゾーンを、受信するユーザーに合わせるように修正（#121）
  - 上部検索エリアが適切に動かないケースの修正（#85, #80）
  - インライン編集を行い、キャンセルを行った後に再度編集を行い保存すると正常な値が保存されない不具合の修正（#95）
  - 顧客ポータルのURLが長い場合、枠をはみ出してしまう不具合の修正（#64, #61）
  - 繰り返し予定や招待予定を作成した場合、終日フラグが外れてしまう不具合の修正（#96）
  - ダッシュボードウィジェットのノートにて、URLに？が含まれている場合に切り取られて保存されてしまう不具合の修正（#48）
  - 活動に顧客担当者を複数名登録した後、詳細入力へ遷移すると顧客担当者が消えてしまう不具合の修正（#10）
  - 終日の予定を時間予定に変更した際に、終日フラグがはずれない不具合の修正
  - PDFを一括出力した場合に、顧客企業名をファイル名に含むように修正
  - デザイン調整（#114, #140, #125, #116, #83, #97, #71, #37, #33）、その他

* その他修正
  - 復数の日本語訳を追加（#72） 
  - DockerコンテナのタイムゾーンをJSTに変更（#154）
  - Docker環境でのインストール時の入力を簡易化するように修正
  - Docker環境下で必要なフォルダが生成されない不具合の修正
  - Docker環境にxdebug3をインストール
  - Docker環境を再起動時に自動で立ち上がるように修正
  - Pull Requestのテンプレートを作成
  - F-RevoCRMのIE11対応を、2022年4月以降非推奨とする文言の追加


## F-RevoCRM7.3.2
### パッチ適用方法
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

### 主な変更点

* 機能改善
  - ユーザーの初回ログイン時に、共有カレンダーのマイグループに所属するユーザーを、自身のみになるように改善
  - 製品モジュールのエクスポート画面の日本語和訳を追加(#31)
  - 項目編集の｢項目を表示｣の日本語和訳を追加(#43)
  - ドキュメントモジュールで「内部」としてURLを保存した際に、新しいタブでページが開くように修正
  - その他、ドキュメントでURLを指定したときの動作を改善
  - 見積、受注、発注、請求モジュールの編集画面にて、手数料が数値以外の場合は0円を設定するように修正
  - カレンダー表示画面にて、マウスオーバー時に表示される活動画面に「活動コピー」機能を追加

* 不具合修正
  - README.mdのアップデート手順に誤りがあったため修正
  - 概要欄や関連から活動を追加する際に、招待者が正常に登録されない不具合を修正
  - スマートフォン表示時に詳細画面で項目タイトルが右寄せになる不具合の修正(#2)
  - ドキュメントの詳細画面でURLを内部で保存するとハイパーリンクにならない問題を修正
  - 見積、受注、発注、請求モジュールの編集画面にて、課税対象地域を変更すると金額がNaNとなる不具合を修正
  - リストの関連リンクから別モジュールへ遷移した場合、左サイドバーのメニューがMARKETINGのものになる不具合の修正(#38)
  - 編集画面においてシステム管理者でないユーザーの場合、詳細情報の配置が崩れる問題を修正
  - Docker環境にてドキュメント保存用フォルダが無いことによってファイルアップロードができない不具合の修正(#5)
  - Docker環境にてJpegファイルがアップロードできない不具合の修正(#24) @zeroadster

* その他修正
  - README.mdに記載されているサンプルURLをexample.comに置換
  - インストーラーにて、環境変数を見て自動でDB設定が入るように修正

## F-RevoCRM7.3.1
### パッチ適用方法
- 差分ファイルを上書き更新してください
- 以下のURLにアクセスし、マイグレーションを実施してください。  
`https://example.com/frevocrm/index.php?module=Migration&view=Index&mode=step1`

### 主な変更点
* 機能改善
  - 日本語翻訳を複数追加
  - サイドバーアイコン部分の表示を改善
  - 個人アイコンを設定した際のアスペクト比を維持するように改善
  - チケットモジュール、FAQモジュールにて、画像を挿入した場合の表示を改善
  - チケットモジュール・FAQモジュールにて、画像が保存できないケースを改善
  - チケットモジュール・FAQモジュールにて、「イメージ」ボタンのプレビュー欄の表示を改善
  - 日報モジュールの「コメント」項目の文字数制限が250文字だった為、TEXT型に変更
  - コメント欄にて、PDFファイルをアップロードした時のプレビューの挙動を改善
  - プロジェクトモジュールの「チャート」画面にて、タスク名表示を改善
  - 活動登録時に時間の選択肢をキーボードで選択した場合の動作を改善
  - モバイル：日報モジュールの概要画面の更新履歴エリアにて、更新日時の表示を改善

* 不具合修正
  - 各モジュールの概要画面に表示される活動の曜日が全て木曜日となる不具合の修正
  - 一覧画面にて、最終更新者のユーザーを選択できない不具合の修正
  - メール送信可能な一覧からメール送信対象をチェックを付けてメール送信を行った際に、ランダムに1通のみメールが送信される不具合の修正
  - リード画面にて、関連メニューのメール部分に件数が表示されない不具合の修正
  - 一般ユーザーで、レポート表示時にエラーが発生する不具合の修正
  - 管理機能「企業の詳細」画面にて、画像がアップロードできないケースがある不具合の修正
  - 初期セットアップ時に日報が追加されない不具合の修正 ※本パッチ適用時に日報モジュールが追加されます

## F-RevoCRM7.3
### 主な変更点

* 機能追加
  - 見積、受注、請求、発注のPDFテンプレートを作成・編集できる機能を追加
  - システム設定に文言変更機能を追加
  - プロジェクトタスクのガントチャートを追加
  - グラフのダッシュボード表示を追加
  - デフォルトのダッシュボードを追加
  - ユーザー一覧に検索機能を追加
  - ユーザーのCSVインポート機能を追加
  - 関連データに対しての簡易検索機能を追加
  - Webフォーム取り込みに添付ファイルの取り込み機能を追加
  - 一覧画面にクイック表示の機能を追加
  - 案件からプロジェクトにコンバートできる機能を追加
  - メールコンバーターのメール自動紐付け機能を追加
  - フォロー機能を追加
  - RSS、ブックマーク機能を追加（復活）

* 機能改善
  - 画面デザインを刷新
  - 各文言を一般的な用語に変更
  - ユーザーのパスワードを8文字以上、アルファベット英数記号を含めるように制限
  - 一覧のスクロール時にヘッダ行が固定されるように改善（一覧画面のみ）
  - チケット（旧サポート依頼）、FAQ（旧回答事例）のテキストエリアの入力欄をリッチテキストに変更
  - 項目の種類に「関連」を追加（他モジュールを紐付ける項目）
  - リスト（旧フィルタ）の複製できるように改善
  - 共有リスト（旧フィルタ）の共有先の設定できるように改善
  - 「登録/編集」権限を「登録」と「編集」の権限に分離
  - 活動のCSVインポート機能を追加
  - 複数のダッシュボード管理に対応
  - ダッシュボードのウェジェットの表示サイズ変更を追加
  - 主要項目（旧概要）と関連一覧の表示設定の柔軟性を強化
  - 課税計算の設定を強化
  - タグ機能（旧タグクラウド）を強化
  - 関連するコメントをすべて表示できるように改善
  - 各レコードの入力元の表示を追加
  - 活動の繰り返し登録をした際に一括で削除や変更ができるように改善
  - ワークフローのレコードの登録、レコードの更新のアクションを強化
  - 初期表示のカレンダー表示（個人、共有、リスト）が選択できるように改善

以上

