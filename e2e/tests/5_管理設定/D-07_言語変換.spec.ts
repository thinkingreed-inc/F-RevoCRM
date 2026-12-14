import { test, expect } from "../../fixtures/isolated";
import type { Page, Locator } from "@playwright/test";
import { generateRandomString } from "../../utils/util";
import { gotoSettings, saveAndSettle, confirmYes } from "../../utils/settings";
import { url } from "../../utils/util";

/**
 * D-07 文言変更 (モジュール管理 > 文言変更 / LanguageConverter)
 *
 * 文言変換ルールの一覧 CRUD。追加/編集/削除はいずれもモーダル(EditAjax)+ AJAX 保存で、
 * 保存後は #listViewContent が差し替えられる(画面遷移はしない)。
 *
 * ルールは全体の翻訳へ影響する設定のため、テストで作成したルールのみを対象に
 * 追加 → 編集 → 削除 を直列で検証し、最後に必ず削除して原状復帰する
 * (共有環境に副作用を残さない)。
 *
 * 【行の特定は必ず after_string(変換後)で行う】
 * 一覧は保存した before_string / after_string をそのまま表示する(#490)。
 * 以前は各セルを ListViewContents.tpl の {vtranslate(...)} に通しており、vtranslate() が
 * LanguageHandler 経由で Settings_LanguageConverter_Module_Model::convertTranslate() を呼んで
 * 登録済みの全ルールを preg_replace で適用していた。そのため before の文言がそのルール自身で
 * after へ置換され、before カラムに before が表示されなかった
 * (DB 上の before_string は正しく保存されており、表示だけが変換されていた)。
 * 再発を検出するため、行に before の文言も表示されていることを確認する。
 *   - 行の特定・存在確認は after_string の文言で行う(before は編集の前後で変わらないため、
 *     追加後と編集後の行を区別できるのは after だけ)。
 *   - 削除対象の特定も、その時点で有効な after_string(追加後は afterAdd、編集後は afterEdit)で行う。
 *
 * 【実画面での変換確認】
 * 一覧の確認だけでは「業務画面の文言が変わるか」を担保できないため、
 * 実在ラベルを対象にしたルールを作って実画面で確認するテストも持つ。
 * 対象は **キャンペーン(Campaigns)** に限定する(対象モジュールを common にすると
 * 全画面に影響し、並列実行中の他 spec を巻き込むため)。「キャンペーン」は
 * 他の spec がセレクタに使っていない文言なので副作用が小さい。
 *
 * さらにフォーム入力後は toHaveValue で値の定着を確認してから保存する
 * (モーダル描画直後の select2 初期化・再レンダリングで入力が失われる事象を早期に検出するため)。
 */
test.describe.serial("管理: 文言変更 (LanguageConverter)", () => {
  const params = { module: "LanguageConverter", view: "List" };
  const token = generateRandomString(8);
  const beforeAdd = `e2ebefore${token}`;
  const afterAdd = `e2eafter${token}`;
  const afterEdit = `e2eafteredit${token}`;

  // データ行(アクションセルを持つ tr)を after_string の文言で特定する。
  // (before は編集の前後で同じなので、行の区別には使えない)
  const rowByAfter = (page: Page, afterText: string): Locator =>
    page
      .locator("tr.listViewEntries")
      .filter({ has: page.locator(".table-actions") })
      .filter({ hasText: afterText });

  // 表示中のモーダル(EditAjax)内のフォームにスコープしたロケータ。
  const form = (page: Page): Locator =>
    page.locator(".modal-content:visible #editCurrency");

  // フォーム項目に値を入れ、定着を確認してから返す。exact な name で個別に
  // 特定し(before/after は同じ class="inputElement" のため name で厳密に分ける)、
  // fill 直後に toHaveValue で確認する(select2 等の再描画で入力が失われるケースを検出)。
  const fillAndConfirm = async (page: Page, name: string, value: string) => {
    const input = form(page).locator(`input[name="${name}"]`);
    await expect(input).toHaveCount(1);
    await input.fill(value);
    await expect(input).toHaveValue(value);
  };

  test("文言変更ルールの追加", async ({ page }) => {
    await gotoSettings(page, params);

    // 「追加」ボタン(triggerAdd → showEditView)でモーダルを開く。
    await page.locator("button.addButton").first().click();
    await expect(form(page)).toBeVisible();

    // 対象モジュール/言語は既定(全モジュール共通 / 全ての言語)のまま、
    // 変更前・変更後の文言を入力する。input[name] を厳密に分けて入れ、定着を確認する。
    await fillAndConfirm(page, "before_string", beforeAdd);
    await fillAndConfirm(page, "after_string", afterAdd);

    // 保存直前にも before/after が各入力に正しく入っていることを再確認する
    // (select2 初期化やモーダル再レンダリングで一方が消える事象への保険)。
    await expect(form(page).locator('input[name="before_string"]')).toHaveValue(beforeAdd);
    await expect(form(page).locator('input[name="after_string"]')).toHaveValue(afterAdd);

    // 保存(SaveAjax の POST を待ってから一覧差し替えの完了を待つ)。
    await saveAndSettle(page, form(page).locator('button[name="saveButton"]'));

    // リロードしても追加したルールが一覧に残っていること。
    // 変更前の文言は、ルール自身で変換されずにそのまま表示されること(#490)。
    await gotoSettings(page, params);
    await expect(rowByAfter(page, afterAdd)).toHaveCount(1);
    await expect(rowByAfter(page, afterAdd)).toContainText(beforeAdd);
  });

  test("文言変更ルールの編集", async ({ page }) => {
    await gotoSettings(page, params);

    // 追加した行(after で特定)をクリックすると編集モーダルが開く(showEditView)。
    await rowByAfter(page, afterAdd).click();
    await expect(form(page)).toBeVisible();

    // 既存の before/after が読み込まれていること(編集対象が正しいことの確認)。
    // フォームの value は DB の生値なので before/after そのものが入っている。
    await expect(form(page).locator('input[name="before_string"]')).toHaveValue(beforeAdd);
    await expect(form(page).locator('input[name="after_string"]')).toHaveValue(afterAdd);

    // 変更後の文言を書き換えて保存する(before_string は不変)。
    await fillAndConfirm(page, "after_string", afterEdit);
    await expect(form(page).locator('input[name="before_string"]')).toHaveValue(beforeAdd);
    await saveAndSettle(page, form(page).locator('button[name="saveButton"]'));

    // リロードして編集内容が反映されていること。
    // before は不変なので、行の特定は新しい after(afterEdit)で行う。旧 after(afterAdd)は表示されない。
    // 注: afterAdd は afterEdit の部分文字列ではない(afterEdit は before/after に "edit" を挟む)
    //     ため、afterEdit で絞った行が afterAdd 由来と混同されることはない。
    await gotoSettings(page, params);
    await expect(rowByAfter(page, afterEdit)).toHaveCount(1);
    await expect(rowByAfter(page, afterEdit)).toContainText(beforeAdd);
    await expect(rowByAfter(page, afterAdd)).toHaveCount(0);
  });

  test("文言変更ルールの削除", async ({ page }) => {
    await gotoSettings(page, params);

    // 対象行(編集後の有効な after = afterEdit で特定)の削除アイコンを押す。
    // 削除リンクは <a title="削除"> 内に .fa-trash を持つ(ListViewRecordActions.tpl)。
    // triggerDelete は確認ダイアログ → AJAX 削除 → loadListViewContents で再描画する。
    const target = rowByAfter(page, afterEdit);
    await expect(target).toHaveCount(1);
    await target.locator('a[title="削除"]').click();
    await confirmYes(page);
    await page.waitForLoadState("networkidle").catch(() => {});

    // AJAX 削除は networkidle が早く解決して反映前に確認してしまうことがあるため、
    // 一覧を開き直して行が消えるまでリトライする(反映ラグに強い確認)。
    await expect(async () => {
      await gotoSettings(page, params);
      await expect(rowByAfter(page, afterEdit)).toHaveCount(0, { timeout: 3000 });
    }).toPass({ timeout: 30000 });
  });

  test("文言変更ルールを作ると実画面の文言が変わり、削除すると元に戻る", async ({
    page,
  }) => {
    test.setTimeout(180000);
    const suffix = generateRandomString(8);
    const beforeText = "キャンペーン";
    const afterText = `E2Eキャンペーン${suffix}`;
    let ruleAdded = false;

    /** キャンペーン一覧を開き、パンくず/見出しに使われる文言を取得する。 */
    const openCampaignList = async () => {
      await page.goto(url("index.php?module=Campaigns&view=List&app=MARKETING"));
      await page.waitForLoadState("networkidle");
    };

    try {
      // === 事前確認: 変換前の文言が画面に出ている ===
      await openCampaignList();
      await expect(
        page.locator("body"),
        "変換前はもとの文言が表示されること"
      ).toContainText(beforeText, { timeout: 20000 });

      // === 1. 対象モジュールを Campaigns に限定してルールを追加する ===
      await gotoSettings(page, params);
      await page.locator("button.addButton").first().click();
      await expect(form(page)).toBeVisible({ timeout: 20000 });

      // 対象モジュール(select2 だが native select はそのまま操作できる)
      await form(page).locator('select[name="modulename"]').selectOption("Campaigns");
      await fillAndConfirm(page, "before_string", beforeText);
      await fillAndConfirm(page, "after_string", afterText);
      await saveAndSettle(page, form(page).locator('button[name="saveButton"]'));
      ruleAdded = true;

      // 一覧にルールが載ったこと
      await gotoSettings(page, params);
      await expect(rowByAfter(page, afterText)).toHaveCount(1, {
        timeout: 20000,
      });

      // === 2. 実画面の文言が変換されていること ===
      await openCampaignList();
      await expect(
        page.locator("body"),
        "ルール適用後は変換後の文言が表示されること"
      ).toContainText(afterText, { timeout: 20000 });
      // 変更後の文言は変更前の文言を含むので、規則が2回以上掛かると "E2EE2Eキャンペーン…" になる
      await expect(
        page.locator("body"),
        "規則は1回だけ掛かること"
      ).not.toContainText(`E2E${afterText}`);

      // === 3. ルールを削除すると元の文言に戻ること ===
      await gotoSettings(page, params);
      const target = rowByAfter(page, afterText).first();
      // 削除リンクは <a title="削除">(ListViewRecordActions.tpl)
      await target.locator('a[title="削除"]').click();
      await confirmYes(page);
      await expect(target).toHaveCount(0, { timeout: 20000 });
      ruleAdded = false;

      await openCampaignList();
      await expect(
        page.locator("body"),
        "削除後は変換後の文言が残っていないこと"
      ).not.toContainText(afterText, { timeout: 20000 });
      await expect(
        page.locator("body"),
        "削除後はもとの文言に戻ること"
      ).toContainText(beforeText, { timeout: 20000 });
    } finally {
      // 失敗時もルールを残さない(全画面の翻訳に影響するため)
      if (ruleAdded) {
        await gotoSettings(page, params).catch(() => {});
        const left = rowByAfter(page, afterText).first();
        if ((await left.count()) > 0) {
          await left.locator('a[title="削除"]').click();
          await confirmYes(page);
          await expect(left).toHaveCount(0, { timeout: 20000 });
        }
      }
    }
  });
});
