# セキュリティコーディング規約

F-RevoCRM で脆弱性を作り込まないための規約。実装（バイブコーディングを含む）と、AI・人によるコードレビューの両方で使う。

- **対象は新規・変更したコードだけ**。vtiger 由来の既存コードを一括で直す目的には使わない（php-cs-fixer / phpstan と同じ方針）。ただし、変更した処理そのものに穴があれば直す。
- **既存コードより規約を優先する**。vtiger から引き継いだコードは時期によって書き方がさまざまで、現在の対策を満たしているとは限らない。手本として挙げたもの以外は、似た処理があっても規約に従う。
- 各ルールの末尾の `(abc1234)` は、そのルールの元になった修正コミット。迷ったら `git show` で実例を見る。
- 脆弱性の報告窓口・公開ポリシーはこの文書の対象外。

## 0. 大原則

1. **外から来る値はすべて信用しない**。リクエストだけでなく、DB に保存済みの値（Webservice・インポート・メール受信・REST 経由で入る）、保存済みのレポート定義やテンプレート、設定値も同じ扱い。「画面入力で無害化済み」という前提を置かない。
2. **許可リストで判定し、判定できなければ拒否する（fail-closed）**。拒否リスト・部分一致・「空なら素通り」は迂回される。ライブラリが読み込まれていないときに素通しする、といった fail-open も作らない。
3. **入口が違っても同じ判定を通す**。画面（Action / View）、`apis/`、`webservice.php`、顧客ポータル、Webform、ShortURL、cron は別の入口（→ 1 章）。判定は 1 つの関数か共通層にまとめ、各入口から呼ぶ。
4. **副作用より前に検証する**。ファイル保存・DB 書き込み・メール送信のあとで拒否しても手遅れ。
5. **コア（`vtlib/` / `includes/` / `modules/Vtiger/`）の改変は、脆弱性修正に限り例外として認める**。モジュール側や呼び出し側で先に守れるならそちらを優先する（d651c404d）。コアを直すときは改変を最小限にし、理由をコミットと PR に書く（bc55d301e, 07f57c98d）。

## 1. 入口と実行コンテキスト

### 公開範囲

- ルートの `.htaccess` が全リクエストを `public/` に書き換える。**Web から直接開ける PHP は `public/` 配下だけ**（805010ec2）。
- **WebUI の仕組み（ログイン確認・csrf-magic・`validateRequest`・`checkPermission`）を通るのは `public/index.php` だけ**。`webservice.php`・`public.php`・`shorturl.php`・`forgotPassword.php`・`changePassword.php`・`healthcheck.php`・Webform（`capture.php`）・顧客ポータル（`api.php`）は、それぞれ独自の認証で動く。
- 新しい処理は `index.php` 経由のハンドラ（Action / View / `apis/`）として作る。`public/` に PHP を置くことは、未認証で公開することと同じ。どうしても必要なら、認証（共有鍵や HMAC を `hash_equals` で比較）、POST 限定、最小限の出力をすべて自前で持たせ、必ずレビューを通す。
- `public/` の外にある PHP（`modules/*/callbacks/`、Mobile の API、`vtigercron.php`、`kcfinder/` など）に、`public/` から中継するファイルを足さない。認証の弱い入口が復活する。
- **実行時に作るファイル（アップロード・生成物・キャッシュ）は `public/` の外に置く**。`public/` はディレクトリ単位で PHP の実行を止めていない。どうしても `public/` の下に置くなら、`public/logo/.htaccess` と同じく全拒否したうえで必要な拡張子だけ許可する（09bce525c）。

### ハンドラの書き方

- `modules/*/actions|views|apis` のファイルには、クラス定義の外で動く処理を書かない。WebUI はログイン確認より前にハンドラのファイルを読み込む。
- `loginRequired()` で false を返すハンドラは、未ログインで誰でも実行できる。インストーラー・移行画面のような機能は、運用中に開けないようにする（4dc743536）。
- CLI 専用のスクリプトは `public/` の外に置き、先頭で `if (PHP_SAPI !== 'cli') { exit(1); }` とする（手本: `setup/regenerate_application_unique_key.php`）。
- セッションは `Vtiger_Session::init()` で開始する。`session_start()` を直接呼ぶと、Cookie の HttpOnly / SameSite / Secure 属性が付かない。

### 管理者として動く場面

- 次の場面では `$current_user` が管理者になっている。**`isPermitted`・QueryGenerator・`getNonAdminAccessControlQuery`・`isViewable` はすべて素通りする**。
  - 顧客ポータルの API、Webform、ShortURL のハンドラ、メールのトラッキング・ブラウザ表示
  - cron、ワークフロー、スケジュールレポート
- この場面では、対象の絞り込みを別の手段で行う。
  - 顧客ポータル: ログインした顧客に紐づくレコードかどうかを、**更新・削除などの副作用より前に**確かめる。
  - Webform: 管理者が定義した項目だけを受け付ける。
  - ShortURL: uid と、ハンドラ内での再検証（→ 7 章）。
  - 特定の利用者に向けてデータを送る処理（メール配信など）: その利用者の権限で絞る。
- 一時的に管理者へ切り替える `VTWorkflowUtils::adminUser()` を使ったら、必ず `finally` で `revertUser()` する。
- 同じプロセスの中で `$current_user` を切り替えると、項目の権限などユーザーを区別しないキャッシュに前のユーザーの結果が残る。切り替えたあとの判定結果を信用しない。

### ログイン

- **ログイン状態を作る処理を新しく書かない**。`Users_Login_Action` と、MFA 後の `Users_MultiFactorAuthentication_Helper::LoginProcess()` の流れに乗せる。ここに、ロックアウト（`isLocked` など）、`session_regenerate_id(true)`、MFA への分岐、`app_unique_key` の設定、ログイン履歴の記録がまとまっている。
- `AUTHUSERID` / `authenticated_user_id` を直接セットしない。MFA の途中の状態を表すセッションキーを、ログイン済みとして扱わない。ログイン前の途中状態では、リクエストで渡されたユーザー ID を信じない。

### Webservice の operation

- operation は `vtws_addWebserviceOperation()` で登録する。`prelogin=1` の operation はセッション無しで実行され、戻り値のユーザーでログインが成立する。
- 通常の operation は最後の引数で `$user` を受け取る。WebUI の判定は通らないので、権限はこの `$user` で自分で確かめる。

## 2. 入力の扱い

- **`$request->get()` の値は「HTML 本文に置ける程度」に purify されているだけ**。属性値・JS・URL・SQL に入れても安全ではない。`"`・`'`・`javascript:` は残る。
- `get()` は、値が `[` か `{` で始まると JSON としてデコードし、**配列を返す**。ID や文字列を期待する箇所では、先に型を確かめる（`is_string` / `ctype_digit`）。配列のキーは purify されない。
- `getRaw()` / `getAllRaw()` は無害化されていない値を返す。使うなら、保存前のサニタイズか出力時のエスケープを自分で持つ。新規コードでは `$_REQUEST` / `$_GET` / `$_POST` を直接読まない。
- **デコード（`urldecode` / `decode_html` / base64 / JSON）は、サニタイズより前に済ませる**。サニタイズのあとでデコードすると、サニタイズが無効になる。
- **リクエストを丸ごとモデルに入れない**（`setData($request->getAll())` など）。受け付ける項目を許可リストで決め、1 つずつ `set` する。`id` などの列まで上書きされる。
- 認証やアクセス制御での同一性（ユーザー名・キーなど）を、SQL の `=` の結果だけで決めない。照合順序 `utf8mb4_general_ci` は大文字小文字と末尾の空白を無視する。DB から取った正規の値を使うか、PHP 側で厳密に比較する。

## 3. SQL インジェクション

### 値

- 値は **`$adb->pquery($sql, $params)` のプレースホルダ `?`** で渡す。IN 句は `generateQuestionMarks($ids)` を使う。空配列だと `IN ()` になるので先に弾く。
- **エスケープして連結する書き方は新規コードでは使わない**（`sql_escape_string` / `addslashes` / `str_replace("'", "''")`）。組み立ての都合でどうしても連結するなら `$adb->quote()` を通す（c27afa9de）。
- `pquery($連結済みのSQL, [])` は防御になっていない。パラメータが空だと文字列のまま実行される。
- LIKE に渡す値は `addcslashes($v, '\\%_')` でワイルドカードを潰してから `LIKE ?` に渡す（fa32f0f9c）。
- `Vtiger_Util_Helper::escapeSqlString` は LIKE 用のエスケープであり、クォートは処理しない。SQL インジェクション対策にはならない。

```php
// NG
$adb->query("SELECT * FROM vtiger_x WHERE phone LIKE '" . $number . "%'");
// OK
$adb->pquery('SELECT * FROM vtiger_x WHERE phone LIKE ?', [addcslashes($number, '\\%_') . '%']);
```

### プレースホルダが使えない箇所

- **数値**（ID・LIMIT・OFFSET・担当者 ID）は `(int)` にして範囲も絞る。例: `max(0, (int)$page)`（c063cfc96, d651c404d, 12ebe7631）。IN 句に直接入れる ID は `array_map('intval', ...)` にする。
- **キーワード**（AND/OR、ASC/DESC、集計関数）は許可リストで正規化する。不正な値は既定値に落とすか例外にする。
  - 結合子: `QueryGenerator::sanitizeConditionGlue()`（61e272d70）
  - 並び順: `strtoupper($o) === 'DESC' ? 'DESC' : 'ASC'`（f2d1f5205, bc565adec）
- **識別子**（テーブル名・列名・別名）にリクエストの値を入れない。
  - 列名は `vtiger_field` などの定義から引くか、実在する項目と照合する（7e3a254ac, 7118b7304）。
  - 照合の前に `^[A-Za-z0-9_]+$` で形式を確かめる（61e272d70）。`Vtiger_Request::getForSql()` は `.`・`:`・`-` も通し、不正なら false を返す（値が配列だと TypeError になる）。使うなら戻り値と型を必ず確かめる。
  - 別名はバッククォートで囲み、中のバッククォートは二重にする（bc565adec）。
  - テーブル名に使う ID は DB で照合した値だけを使う（e0ea6f611）。
- コアの関数が中で SQL を連結している場合は、呼び出し側で型を確定させてから渡す（d651c404d）。

### 保存された定義・独自のクエリ言語

- レポート定義・PDF テンプレートのように、**保存しておいて後で SQL に組み込む値は、保存時と実行時の両方で検証する**。DB にある値を信用しない（bc565adec, 7118b7304）。
- VTQL に値を `sprintf` で埋め込まない。ID は `^\d+x\d+$` などで形式を確かめてから使う（12ebe7631）。
- 独自にエスケープするなら、MySQL がバックスラッシュをエスケープとして扱う点まで考える（c063cfc96 の `'a\'`）。
- **認可の条件を利用者が指定した条件と連結するときは、OR で外れない形にする**。`権限条件 AND (利用者の条件)` と括弧で囲むか、OR の項ごとに権限条件を付ける（c063cfc96）。

## 4. 認可

### 処理の順番と書き方

- 順番は **認証 → リクエスト検証（`validateRequest`）→ 権限確認（`checkPermission`）→ 処理**（bc55d301e）。
- **`checkPermission` は false を返さず例外を投げる**。フレームワークは戻り値を見ていない。Action / View では `AppException`、`apis/` では `ApiForbiddenException` を投げる（7118b7304）。
- **WebUI はモジュール単位の権限を確かめていない**。各ハンドラの `checkPermission` が唯一の関門になる。`requiresPermission()` を空にしたり、`checkPermission()` を `return true` だけにしたりしない。上書きするなら、モジュール単位の権限（`isPermitted($module, 'DetailView')` など）も自分で確かめる。
- `requiresPermission()` では `module_parameter` と `record_parameter` を正しく書く。
  - `module_parameter` を省略すると、文字列 `'module'` というモジュール名で判定され、管理者も含めて常に拒否される。指定したのに値が空のときは、record から推定したモジュール名や、前の判定のモジュール名が使われる。
  - **`record_parameter` を省略すると、レコード単位の判定がされず、モジュール単位の判定だけになる**。レコードを扱う処理では必ず書く。
- **権限を判定するモジュール名と、処理するモジュール名を同じ値から取る**。`source_module` などの別のパラメータで判定し、`module` で保存する、という書き方をしない。別の値を使うなら、両者の一致を確かめる。
- 管理者向けの機能は `$currentUser->isAdminUser()` で絞る（f952212a0）。

### Settings（管理画面）

- Settings のハンドラは `Settings_Vtiger_Index_View` / `Settings_Vtiger_Index_Action` / `Settings_Vtiger_Basic_Action` を継承する。管理者チェックはこれらの `checkPermission` が持っている。
- 一般モジュール向けのクラス（`Vtiger_SaveAjax_Action` など）を継承しない。`isPermitted` は `parent=Settings` を見ても管理者判定にならない。
- **`Settings_Vtiger_Index_Action` は View を継承しており、`validateRequest` も View のもの（特定の view では Referer の検査まで省く）**。状態を変える Settings の Action は、必ず `validateRequest` で `validateWriteAccess()` を呼ぶ。

### レコード単位の認可

レコード ID を受け取ったら、次をすべて確かめる。モジュール単位の権限だけで済ませない。

1. ID の形式（整数、または `\d+x\d+`）
2. レコードの存在と状態（削除済みかどうか。`deleted` は基本テーブルを正とする）
3. 所属モジュールが期待どおりか: `getSalesEntityType($id) === $moduleName`（cf03dd3d7, 2317ab18d）
4. レコード単位の権限: `Users_Privileges_Model::isPermitted($module, $action, $id)`（3e686abd0）

```php
// OK: 副作用の前に、モジュール一致とレコード権限を確かめる
if (!ctype_digit((string)$parentId)
    || getSalesEntityType($parentId) !== $parentModule
    || !Users_Privileges_Model::isPermitted($parentModule, 'DetailView', $parentId)) {
    throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
}
```

- 権限判定には対象 ID を確実に渡す。未定義の変数や null を渡すと、モジュール単位の判定に退化する（30f282c65）。
- 一括操作は、受け取った ID の一覧をレコード単位の権限と状態で絞ってから処理する（3e686abd0）。
- 削除など破壊的な処理の対象を、リクエストで渡された別の ID から導かない（2317ab18d）。
- 関連付け（`addRelation`）の前に、親レコードについてもモジュールの一致と権限を確かめる。`addRelation` 自体は権限を見ない。
- `isPermitted` の引数は 3 つ（第 4 引数は無い）。`Users` / `Home` / `uploads` は `parenttab=Settings` でない限り無条件で許可される。Users を扱う処理は自分で判定する（手本: `Users_Save_Action::checkPermission`、ユーザー名の変更は `isPermittedToChangeUsername`）（915cbee6b）。
- `hasModulePermission()` の引数は tabId。`hasModuleActionPermission()` はモジュール単位の判定だけで、レコードは見ない。

### 保存時の項目・値の検証

- **新しい保存処理では、作成・編集のどちらでも `$fieldModel->isEditable()` を満たす項目だけをリクエストから受け取る**。作成時はプロファイルの非表示・読み取り専用の設定が DB 書き込み時に効かないので、受け取る側で絞る。
- 担当者（`assigned_user_id`）は、`Users_Record_Model::getAccessibleUsersForModule($module)` / `getAccessibleGroupForModule($module)` に含まれることを確かめる（手本: Webservice の `hasAssignPrivilege`）。
- 選択肢（picklist）の値は、`$fieldModel->getEditablePicklistValues()` に含まれることを確かめる。含まれない値は黙って捨てず、拒否する。

### Documents（フォルダ権限）

- `isPermitted` はドキュメントのフォルダ権限を見ない。**Documents に触る経路では `Documents_FolderPermission` も必ず通す**（bcd8e40d2, 8800f7bfd, b2be4f704, a7142152d）。
  - リクエスト単位: `parent::checkPermission($request); Documents_FolderPermission::checkRequestAccess($request);`（編集なら `checkRequestEdit`）
  - 個別に判定: `canAccessDocument` / `canEditDocument`。例外で止めるなら `assertDocumentAccess`
  - 一覧の絞り込み: `filterAccessibleDocuments`
- メール添付・関連付け・プレビュー・Webservice のように、Documents の外から触る経路を忘れない。

### 一覧・検索・件数・集計（複数のレコードを SQL で取る場合）

- 一覧・検索・件数（COUNT）・集計・ダッシュボード・関連一覧・CSV 出力などで複数のレコードを取るときは、**共有設定（非公開・ロール・グループ）に基づくアクセス制御を必ずかける**。モジュール単位の権限だけでは、見てはいけない他人のレコードが混ざる。
- 第一の選択肢は **`QueryGenerator`**。`getFromClause()` がアクセス制御の JOIN を自動で付ける。Webservice の `vtws_query` も同じ仕組みを通る。
- SQL を自分で書くなら、**`Users_Privileges_Model::getNonAdminAccessControlQuery($module)` を FROM 句に付ける**。関連先のモジュールなら `$moduleModel->getNonAdminAccessControlQueryForRelation($relatedModuleName)` を使う。
  - 戻り値は **JOIN 句**であり、WHERE の条件ではない。管理者や、共有設定が公開のモジュールでは空文字が返る。空文字が返ることを前提に組み立てる。
  - 既存の一覧クエリ（`getListQuery` や QueryGenerator）の組み立て方に合わせて付ける。
- 取ったあとで 1 件ずつ `isPermitted` で絞る書き方は、件数やページングがずれるので一覧には使わない（単発の処理なら可）。
- **一覧だけ絞って、件数・合計・グラフ・エクスポートを絞り忘れない**。同じ画面の別クエリから、見えないレコードの存在や金額が漏れる。
- Documents の一覧は、さらにフォルダ権限で絞る（`Documents_FolderPermission::buildAccessibleConditionSql` / `filterAccessibleDocuments`）（a7142152d）。
- 管理者として動く場面（→ 1 章）では、これらの制御がすべて素通りする。

### 返す値の絞り込み

- JSON API は、レコード単位の権限に加えて項目単位の権限（`$fieldModel->isViewable()`）で絞ってから返す。関連レコード・参照項目の表示名も、それぞれのレコードの権限で判定する（7e3a254ac）。
- 秘密値（accesskey・パスワードハッシュ）は本人と管理者にしか返さない（915cbee6b）。
- Users の権限に関わる項目（`is_admin` / `roleid` / `status` / `user_name`）は、本人による更新でもサーバ側で現在の値に固定する（915cbee6b）。

## 5. CSRF・状態を変える処理

- **状態を変える処理は `validateRequest()` をオーバーライドし、`$request->validateWriteAccess()` を呼ぶ**（POST 限定と CSRF トークンの検証）。既定の `validateReadAccess()` は Referer があるときにそれを見るだけで、Referer が無ければ GET でも通る（f952212a0）。csrf-magic が検査するのは POST だけ。
- `apis/` も同じ。`Vtiger_Api_Controller` の既定は読み取り用。Settings の Action も同じ（→ 4 章）。
- mode で分岐する Action / API は、**読み取り mode を許可リストに書き、それ以外（未知の mode を含む）は書き込みとして扱う**（ecbe599a9, b5b8947db, ebe7ed3a4）。

```php
public function validateRequest(Vtiger_Request $request)
{
    $readModes = ['list', 'detail'];
    if (in_array($request->get('mode'), $readModes, true)) {
        return $request->validateReadAccess();
    }
    return $request->validateWriteAccess();
}
```

- GET で状態を変える処理を作らない。
- CSRF 検証を外す条件（`Vtiger_CsrfMagicPolicy::shouldSkip()`）を増やさない。どうしても必要なら、mode のような補助パラメータでは決めず、module と action の厳密一致で決め、型も確かめる（2e8babd84）。
- フロントからのトークンの付け方:
  - jQuery / `app.request.*`（XHR）の POST と、サーバが出力する `<form method="post">` には自動で付く。tpl の form には `method="post"` をクォート付きで書く。
  - **`fetch()` と、JS で後から作った form には付かない**。`window.csrfMagicName` / `window.csrfMagicToken` を自分で付ける。React では取得処理を共通の関数にまとめる。
  - トークンが付かずに拒否されたとき、CSRF の除外を増やしたり GET に変えたりして「直さない」。

## 6. XSS

### DB の値はどこでエンティティ化されるか

- HTML エンティティ化は保存時ではなく、**PearDatabase の読み出し時（`fetch_array` / `query_result` / `fetchByAssoc` など）に `to_html` で行われる**。Webservice やインポートからは生の HTML が保存されうる。
- 次の経路では読み出し時のエンティティ化も起きない。出力するなら自分でエスケープする。
  - `raw_query_result_rowdata`、`fetchByAssoc($r, $n, false)`、`SqlResultIterator`
  - `action=ExportData` のリクエスト全体
- **`decode_html` や `vtranslate` を通した値は生の HTML に戻る**ので、必ずエスケープかサニタイズをかけてから出す（1893b9891, 8099cf4e0, c3ccd8a42）。逆に、比較・JSON・パスなど HTML 以外に使うときは `decode_html` してから使う。

### Smarty

- **Smarty は自動エスケープしない**。`{$X}` は生のまま出力される。
- 文脈に合わせて使い分ける。

| 文脈 | 書き方 |
|---|---|
| 本文・属性値（ダブルクォートで囲む） | `{decode_html($v)\|escape:'html'}` |
| `<script>` 内の JS の文字列 | `{decode_html($v)\|escape:'javascript'}` |
| `<script>` 内の JSON | `Vtiger_Functions::jsonEncode()`（`JSON_HEX_TAG` などを付けて出力する） |
| 属性値に入れる JSON | `"{Zend_Json::encode($x)\|escape:'html'}"`（ダブルクォートで囲む） |
| URL のパラメータ | `{$v\|escape:'url'}` |
| HTML として出したいリッチテキスト | `{$v\|vtlib_purify}` |

- **インラインのイベント属性（`onclick="..."` など）に値を埋め込まない**。属性の中では HTML のエンティティ復号が JS より先に起きるので、`escape:'javascript'` では防げない。値は `data-*="{...|escape:'html'}"` に置き、JS から読む。
- 属性値は必ずクォートする。`Zend_Json::encode` は `'` をエスケープしないので、シングルクォートの属性に入れない。
- `vtlib_purify` はタグをサニタイズするだけでエスケープではない。属性値の中に置くと `"` で抜けられる。属性値には `escape` を使う。
- 利用者が入力した値を `vtranslate()` に通して表示しない。翻訳キーではない値まで HTML をデコードしてしまう（c3ccd8a42）。`vtranslate` の第 3 引数以降に渡す外の値は、エスケープしてから渡す。
- ユーザー由来の文字列をテンプレートとして描画しない（`string:` / `eval:` リソース）。テンプレート名をリクエストから決めない。Smarty には security policy が設定されていない。

### PHP で HTML を組み立てる場合

- `htmlspecialchars($v, ENT_QUOTES, 'UTF-8')` を通す（a6dea878b, c3ccd8a42）。`Vtiger_Util_Helper::toSafeHTML` も同じ働き。`toVtiger6SafeHTML` は `<a><br>` を属性付きで残すので、エスケープにもサニタイズにもならない。
- 例外のメッセージは画面にそのまま（デコードされて）表示される。例外メッセージに入力値・SQL・パスを入れない。

### 差し込みタグ（メールテンプレート・ワークフロー・PDF）

- 既存の差し込み処理は、値を HTML エスケープしない。さらにメール送信時に本文がもう一度デコードされる経路がある。
- 差し込み処理を新しく書くなら、値を `htmlspecialchars` してから置換し、送信・描画までの間に再デコードされないことを確かめる。

### JavaScript

- 純粋なテキストは `.text()` で入れる。
- HTML を文字列連結で組み立てるときや `.html()` に渡すときは、外から来た値を `app.helper.purifyContent()`（DOMPurify）に通す（70565367a, c499b4575）。
- **`purifyContent` と `app.htmlEncode` は `"` をエスケープしない**。タグの外側の本文にだけ使う。属性値は文字列連結で組み立てず、`jQuery('<a>', {title: v, href: u, text: t})`・`.attr()`・`setAttribute`・`createElement` で設定する。
- **`app.helper` の表示系はほぼすべて HTML として描画する**: `showConfirmationBox` / `showAlertBox` / `show*Notification` / `showInfoMessage` / `showErrorMessage` / `showProgress` / `showModal`、popover の title・content。外の値を入れるときはエスケープするか、bootbox 系なら `htmlSupportEnable: false` を指定する。サーバのエラーメッセージ（`err.message`）も外の値として扱う。
- **`.text()` / `.val()` / `getAttribute` で取り出した値は、エンティティが復号された生の文字列**。これを `.html()`・HTML の文字列連結・`document.write` に戻さない。`app.htmlDecode` / `app.getDecodedValue` は中で `.html()` を使うので、生の HTML を渡さない。
- select2 の `formatResult` / `formatSelection` の戻り値は HTML として扱われる。表示文字列は第 3 引数の `escapeMarkup` に通す。`escapeMarkup` を上書きしない。`vtUtils.stripTags` は許可したタグの属性を残すので、サニタイズの代わりにしない。
- Bootstrap の tooltip / popover で `html: true` のときは、`sanitize: false` にしない。`whiteList` に `on*` 属性を足さない。`Constructor.DEFAULTS` をグローバルに書き換えない（全 popover に効く）。
- URL を `href` / `src` / iframe に入れるときは、保存時と出力時の両方でスキームを許可リスト（`http` / `https`、必要なら `mailto` / `tel`）で判定する（手本: `Vtiger_IFrameWidget_Action`）。
- 外部の URL を `window.open` で開くときは `noopener` を付ける。URL のパラメータは `URLSearchParams` か `{data: obj}` で組み立てる。
- リッチテキストエディタ（Jodit）に入れる HTML は、初期値・setData・insertHtml の**すべての経路**で DOMPurify を通す（82083ec1f）。
- `eval` / `new Function` / 文字列を渡す `setTimeout` は使わない。

### React（`assets/react-web-components/`）

- `dangerouslySetInnerHTML` は新しく使わない。どうしても使うなら、サニタイズした値だけを渡し、理由をコメントに書く。DOMPurify は React パッケージの依存に入っていないので、`window.DOMPurify`（画面で読み込み済み）を使うか、依存に追加する。サーバが組み立てた HTML を出すなら、サーバ側で値を 1 つずつエスケープしてあることを確かめる。
- Web コンポーネントに tpl から値を渡すときは、ダブルクォートの属性に `|escape:'html'` を付ける。`createWebComponent` は属性を `JSON.parse` し、失敗したら文字列のまま渡すので、コンポーネント側で props の型と値を実行時に確かめる。
- 本番で props やレスポンスを `console.log` しない。
- サーバから受け取る JSON は `src/types` で型を付ける（CLAUDE.md の規約どおり）。

### CSP

- CSP（`includes/http/Response.php`）は `'unsafe-inline'` / `'unsafe-eval'` を許可しているので、XSS 対策として当てにしない。許可先を足すときは `$csp_allowed_domains` を使い、`header()` で個別に上書きしない。

## 7. ファイル

### パス

- **ファイルのパスや名前をクライアントから受け取らない**。ID だけを受け取り、DB で引き直し、そのレコードの権限を確かめる（1fba83053）。
- 最後に `realpath` で得たパスが、許可したディレクトリの配下にあるかを確かめる。比較相手には末尾にディレクトリの区切り文字を付ける（付けないと `storage2/` のような兄弟ディレクトリが通る）。

```php
$base = realpath($root . '/storage') . DIRECTORY_SEPARATOR;
$real = realpath($path);
if ($real === false || strpos($real, $base) !== 0) {
    throw new AppException('Invalid file');
}
```

- `Vtiger_Utils::checkFileAccessForInclusion` / `checkFileAccess` を、利用者の入力から作ったパスの検証に使わない。前方一致に区切り文字が無く、`config.inc.php`・`user_privileges/`・`logs/` も通る。
- パスで許可・除外を判定するときは部分一致を使わず、正規化したパスの前方一致で判定する（805010ec2）。
- パスの成分を取り除くのに `basename()` を頼らない（ロケールによってマルチバイト文字が欠ける）（091b37e32）。

### アップロード

- **手本は `CompanyLogoUploader`**（09bce525c）。
  - `is_uploaded_file` で正規のアップロードか確かめる。
  - クライアントが申告する MIME（`$_FILES[..]['type']`）とファイル名の拡張子は信じない。中身で判定する（画像なら `getimagesize`）。
  - `<?php` / `<?=` を含むものは拒否する。
  - **拡張子はサーバが付ける**。元の名前を残すなら、`.`・パス区切り・制御文字を潰す（5be2a5b27）。
- 保存先は `public/` の外（→ 1 章）。`Vtiger_Util_Helper::getEncryptedFileName()` で作った名前は推測可能なので、名前を知られないことを防御にしない。
- 同じ種類のアップロードが複数の経路にあるなら、1 つの共通処理にまとめる。

### ダウンロード

- ダウンロードは `Documents_Record_Model::streamFile()` を使う。Content-Disposition のファイル名から改行と `"` を除き、RFC 5987 形式を併記する。
- Content-Type は `application/octet-stream` に固定するか、サーバが判定する。DB の `type`（アップロード時のクライアント申告）を使わない。

### ZIP の展開

- エントリ名の `..`・絶対パス・シンボリックリンクを拒否し、展開先の `realpath` 配下に収まることを確かめる。展開後のサイズと件数に上限を付ける。`vtlib/Vtiger/Unzip.php` はエントリ名を検証しないので、外から来た ZIP には使わない。

### PHP ファイルへの書き込み

- `config.inc.php` などの PHP ファイルに値を書き出すときは、**`var_export((string)$v, true)` でリテラルにする**。文字列連結で `'...'` を組み立てない（30785379e）。
- 既存の行を置き換えるときは、`preg_replace` の置換文字列に値を入れない（`\` と `$1` が解釈される）。`str_replace` か `preg_replace_callback` を使う。置き換える行がちょうど 1 行であることを確かめる（bdc785216）。
- 権限ファイル生成用の `construct*` 系の関数や `escape_single_quotes` を、新しいコードで使わない。バックスラッシュを処理しない。
- 書き込む値は許可リスト（マスタ）で確かめ、書き換えられる利用者も絞る。
- 書いたあとは `opcache_invalidate($file, true)` を呼ぶ。

## 8. 秘密値・トークン・パスワード

### 生成と比較

- 鍵・トークン・一時パスワードは **`random_bytes` / `random_int`** で作る。`rand` / `mt_rand` / `uniqid` / `md5(time())` は使わない（64ba04d67, 6f4e1db59, fa32f0f9c）。既存のヘルパー `makeRandomPassword()` / `Vtiger_Functions::generateRandomPassword()` も内部で `rand()` を使うので、秘密値の生成に使わない。
- 秘密値の比較は **`hash_equals`** を使う。`==` は `0e...` 同士が一致する。比較の前に、非文字列・空の値を拒否する（fa32f0f9c）。
- 鍵が未設定・空・初期値（`_VT_APP_UNIQKEY_` など）なら、トークンを作らず照合も通さない。
- 未認証で開ける URL に載せるトークンは、推測できる値のハッシュ（`md5(ファイル名)` など）にしない。**用途ごとに派生させた鍵で、対象 ID を含めて HMAC-SHA256 を取る**（07f57c98d, c76760b51）。

```php
$purposeKey = hash_hmac('sha256', 'vtiger-showfile', $appKey);
$token = hash_hmac('sha256', $fileId . "\0" . $fileName, $purposeKey);
```

- `Vtiger_ShortURL_Helper` は未認証で開け、uid が唯一の認可キーになる。
  - 認可に使う URL は `onetime` にする。
  - 有効期限の列は無いので、期限は `handler_data` に時刻を入れてハンドラ側で確かめる（手本: `Users/handlers/ForgotPassword.php`）。
  - 照合に `compareEquals()`（ゆるい比較）を使わず、`hash_equals` を使う。

### 保存

- パスワードは `password_hash` / `password_verify` でハッシュ化する。Users は `encrypt_password(..., 'PHASH')` を使う。`compareEncryptedPassword` の既定モードや、MD5 / CRYPT のモードは使わない。
- **既存の可逆変換（`Encryption` クラス、`Vtiger_Functions::toProtectedText` / `fromProtectedText`）は鍵を持たない難読化であり、暗号化ではない**。新しく秘密値を持つときは、まず保存しないで済まないか、ハッシュで済まないかを考える。可逆に保存する必要があるなら、既存の部品を流用せずに設計してレビューを受ける。

### 置き場所と漏えい

- 秘密値は git 管理外の `config.inc.php` にだけ置く。`config.customize.php`・`config_override.php`・`config.performance.php`・`config.security.php` などは git で管理されている。コード内の定数やプロパティにも書かない。
- `application_unique_key` などのマスター鍵を、URL・HTML・JS・外部サービスに出さない（c76760b51）。
- 配布物（dump・config・setup スクリプト）に、全環境で同じになる認証情報や鍵を残さない。インストール時に環境ごとに作る（8877ba71f, bdc785216）。
- ログに秘密値（パスワード・トークン・accesskey・TOTP シークレット）を出さない。
  - `pquery` のデバッグログにはパラメータが平文で出る。秘密値を扱うクエリは、ログに出ても困らない形にする。
  - `logSqlTiming` を有効にすると、リクエストの値（ログイン時のパスワードを含む）が DB に保存される。本番で有効にしない。

## 9. その他

- `unserialize` を外から来る値に使わない。使うなら `['allowed_classes' => false]` を付ける。データの受け渡しは JSON にする。
- `eval` は使わない。シェルコマンドは極力使わず、使うなら引数を `escapeshellarg` で渡す。
- 外部の URL に接続する処理（SSRF のおそれ）では、接続先を許可リストで絞り、リダイレクトを追わない（`CURLOPT_FOLLOWLOCATION` を使わない）。
- リダイレクト先をリクエストの値から組み立てない。組み立てるなら `'index.php?' . $request->getReturnURL()` / `http_build_query` の形にし、`//example.com` や `/\example.com` のような外部 URL も拒否する。
- **JSONP を新しく作らない**（`setEmitJSONP`、`callback` パラメータ）。`apis/` は `sendJsonResponse`（`application/json`）を使い、HTML や生テキストで返さない。
- CSV に書き出すセルが `=` `+` `-` `@` タブ・改行で始まるなら、先頭に `'` を付ける（数式インジェクション）。
- 正規表現のパターンに値を入れるなら `preg_quote($v, '/')` を通す。置換文字列に外の値を入れるなら `preg_replace_callback` か `str_replace` を使う。
- XML の解析で `LIBXML_NOENT` / `LIBXML_DTDLOAD` を付けない（XXE）。TCPDF の `K_TCPDF_CALLS_IN_HTML` を有効にしない。
- エラー画面・JSON のエラーに、SQL・スタックトレース・パスを出さない。`$adb->dieOnError = true` や `display_errors` の変更を新しく入れない。独自の入口では `healthcheck.php` と同じく `display_errors=0` にする。
- レコードの更新は `Vtiger_Record_Model::save()` を通す。テーブルを直接 UPDATE すると、ModTracker（変更履歴）もワークフローも動かない。Documents の訂正・削除・ダウンロードに新しい経路を作るときは `Documents_AuditLogger` を呼ぶ（電子帳簿保存法の要件）。
- WebUI と `Vtiger_Response` を通らない独自の入口では、`X-Content-Type-Options: nosniff` / `X-Frame-Options` を PHP で出す。`.htaccess` の mod_headers に頼らない。
- 新しいライブラリは composer で入れ、`libraries/` や `public/layouts/v7/lib/` に追加しない。同梱の古いライブラリ（PHPExcel、kcfinder、同梱の PHPMailer など）を新しいコードから直接使わない。メールは `Vtiger_Mailer` を通す。
- 開発・検証用のスクリプトや、参照元の無いエントリポイントをリポジトリに残さない（4f99fde85）。

## 10. テスト要件

### 必須

- **脆弱性を修正したら回帰テストを付ける**。修正前に通ってしまう攻撃入力が、修正後は拒否されることを確かめる。
- **拒否されるケースと正常に通るケースを対で書く**。拒否だけだと、何でも拒否する実装でもテストが通る。
- 配置は CLAUDE.md の規約どおり。DB を使わない検証処理は `tests/Unit/`、権限など DB を使うものは `tests/Integration/` に置く。

### 書き方

- 検証処理（サニタイズ・形式チェック・権限判定）は static メソッドや関数に切り出し、Unit テストから直接呼べるようにする（61e272d70 の `ConditionGlueTest`、c063cfc96 の `VtqlInjectionGuardTest`）。
- 攻撃入力は `#[DataProvider]` に名前を付けて並べる。最低限、次を入れる。
  - SQL: `' OR 1=1 -- `、`UNION SELECT`、`\`、`%`、`_`、`OR SLEEP(1) OR`
  - コード注入: `'` で閉じる入力、`\'` で閉じる入力
  - XSS: `"` で属性を閉じる入力、`<img src=x onerror=...>`、`javascript:` スキーム
  - 型の混乱: 配列、null、空文字、`0e...`、`1e1` と `10`
  - 未知の値: 未知の mode、許可リストに無いキーワード
- SQL の組み立ては、`pquery` を記録するだけのスタブを `$GLOBALS['adb']` に差し込み、**SQL 文字列が固定で、値が params 側にあること**を確かめる（fa32f0f9c）。
- PHP ファイルへの書き込みは、一時ディレクトリのファイルに書いて include し、値が文字列として戻ることと副作用が無いことを確かめる（30785379e の `BaseCurrencyConfigTest`）。
- 権限の修正は Integration テストで、権限の無いユーザー・権限のあるユーザー・管理者の 3 通りを確かめる。
  - `tests/Support/RecordPermissionTestCase.php`: `createRestrictedUser(['Accounts' => ['DetailView']])` で、指定した操作だけ拒否されたユーザーを作れる（7e3a254ac）。
  - `tests/Support/DocumentsTestCase.php`: `loginAs` / `createFolder` / `setFolderPermissions` でフォルダ権限を確かめられる（8800f7bfd）。
- CSRF の修正は、`$_SERVER['REQUEST_METHOD'] = 'GET'` で書き込み mode が拒否され、読み取り mode が通ることを確かめる（ecbe599a9 の `SettingsApiWriteAccessTest`）。
- 拒否の確かめは、例外の型とメッセージ（またはエラーコード）まで見て、別の理由で落ちているのではないことを区別する。

## 11. レビューチェックリスト

AI・人のどちらがレビューする場合も、差分に次の観点を当てる。指摘には重大度を付ける。

### 重大度

- **High**: 未認証または一般ユーザーで成立する SQL インジェクション・RCE（任意のコード実行）・任意ファイルの読み書き・権限昇格・他人のデータの閲覧や変更（IDOR）、秘密鍵の漏えい
- **Medium**: 格納型 XSS、CSRF、管理者だけが成立させられる注入、項目単位の情報漏えい、弱い乱数で作ったトークン
- **Low**: 反射型で影響が限られる XSS、多層防御の欠落（他の層で守られている）、ログへの軽微な情報出力

### チェック項目

**入口・入力**
- [ ] `public/` に PHP や書き込み先を足していないか。足したなら独自の認証・POST 限定・出力の最小化があるか
- [ ] 管理者として動く場面（ポータル・Webform・ShortURL・cron・ワークフロー）で、対象を別の手段で絞っているか
- [ ] `get()` の値を型を確かめずに使っていないか（配列が来る）。リクエストを丸ごとモデルに入れていないか

**SQL**
- [ ] リクエスト・DB・設定から来た値が、プレースホルダ以外の形で SQL に入っていないか（識別子・ORDER BY・LIMIT・結合子を含む）
- [ ] 権限の条件が、利用者の指定した条件の OR で外れないか

**認可**
- [ ] 新しい Action / View / API に `checkPermission` があり、モジュール単位の権限まで確かめ、失敗時に例外を投げているか
- [ ] 権限を判定するモジュール名と、処理するモジュール名が同じ値から来ているか
- [ ] レコード ID を受け取る処理で、形式・存在・所属モジュール・レコード単位の権限を確かめているか。Documents ならフォルダ権限も
- [ ] 複数のレコードを取る SQL（一覧・件数・集計・エクスポート）に、QueryGenerator か `getNonAdminAccessControlQuery` によるアクセス制御がかかっているか
- [ ] 保存処理で、編集可能な項目・担当者・選択肢の値を確かめているか
- [ ] Settings のハンドラが Settings の基底クラスを継承しているか
- [ ] 同じ処理に別の入口（apis / webservice / ポータル / Mobile）がある場合、そちらでも同じ判定が効くか
- [ ] 返す JSON に、権限の無いレコード・項目・秘密値が混ざっていないか

**CSRF**
- [ ] 状態を変える処理が `validateWriteAccess` を通るか。mode 分岐は許可リストになっているか
- [ ] `fetch()` や JS で作った form の POST にトークンを付けているか

**XSS**
- [ ] テンプレートで `decode_html` / `vtranslate` の結果を、エスケープせずに出していないか
- [ ] インラインのイベント属性に値を埋め込んでいないか。属性値はクォートされ、`escape:'html'` されているか
- [ ] JS で `.html()`・文字列連結・`app.helper` の表示系・`dangerouslySetInnerHTML` に外の値を渡していないか。属性値を文字列連結で作っていないか
- [ ] `href` / `src` に入れる URL のスキームを確かめているか

**ファイル・秘密値・その他**
- [ ] ファイルのパス・名前・拡張子・MIME をクライアントの値から決めていないか
- [ ] PHP ファイルへの書き込みで `var_export` を使い、`preg_replace` の置換文字列に値を入れていないか
- [ ] トークン・鍵を `random_bytes` で作り、`hash_equals` で比較しているか。鍵が空なら拒否しているか
- [ ] 秘密値をログ・URL・レスポンス・git 管理下のファイルに出していないか
- [ ] 検証が副作用（保存・送信）より前にあるか
- [ ] 脆弱性の修正に回帰テストがあり、拒否と許可が対になっているか
