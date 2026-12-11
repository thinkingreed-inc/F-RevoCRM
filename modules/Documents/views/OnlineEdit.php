<?php

/**
 * ブラウザでの編集画面（編集サーバーの画面を全画面の iframe で開く）
 *
 * トークンを発行し、編集サーバーの編集画面へ access_token を POST で渡す
 * （URL に入れないため、ブラウザの履歴・Referer に残らない）。
 * 同じドキュメントを開いた人は、編集サーバー上で同じ編集画面に入る（同時編集）。
 */
require_once 'modules/Documents/utils/FolderPermission.php';
require_once 'modules/Documents/utils/OnlineEditor.php';

class Documents_OnlineEdit_View extends Vtiger_IndexAjax_View
{
    /**
     * @return list<array<string, string>>
     */
    public function requiresPermission(Vtiger_Request $request): array
    {
        $permissions = parent::requiresPermission($request);
        $permissions[] = ['module_parameter' => 'module', 'action' => 'DetailView', 'record_parameter' => 'record'];
        return $permissions;
    }

    public function checkPermission(Vtiger_Request $request)
    {
        parent::checkPermission($request);
        Documents_FolderPermission::checkRequestAccess($request);
        return true;
    }

    public function process(Vtiger_Request $request): void
    {
        $recordId = (int) $request->get('record');
        $recordModel = Vtiger_Record_Model::getInstanceById($recordId, 'Documents');
        $fileName = decode_html(self::stringValue($recordModel->get('filename')));
        $locationType = self::stringValue($recordModel->get('filelocationtype'));

        $actionUrl = null;
        if ($locationType === 'I' && $fileName !== ''
                && Documents_OnlineEditor::isEditableFormat($fileName)) {
            $actionUrl = Documents_OnlineEditor::getEditActionUrl($fileName, $recordId);
        }
        if ($actionUrl === null) {
            $this->renderMessage(vtranslate('LBL_ONLINE_EDIT_UNAVAILABLE', 'Documents'));
            return;
        }

        $user = Users_Record_Model::getCurrentUserModel();
        $issued = Documents_OnlineEditor::issueToken($recordId, (int) $user->getId());
        $actionUrl .= '&closebutton=1&lang=' . rawurlencode(Documents_OnlineEditor::editorLanguage(self::stringValue($user->get('language'))));

        $this->sendCsp($actionUrl);
        $detailUrl = 'index.php?module=Documents&view=Detail&record=' . $recordId;
        $title = $fileName . ' - ' . vtranslate('LBL_ONLINE_EDIT', 'Documents');
        $editorOrigin = Documents_OnlineEditor::origin($actionUrl);

        $h = static function (string $value): string {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        };
        $js = static function (string $value): string {
            return (string) json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        };

        echo '<!DOCTYPE html><html><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="referrer" content="no-referrer">'
            . '<title>' . $h($title) . '</title>'
            . '<style>html,body{margin:0;height:100%;overflow:hidden}iframe{border:0;width:100%;height:100%;display:block}</style>'
            . '</head><body>'
            . '<form id="wopi-form" method="post" target="wopi-frame" action="' . $h($actionUrl) . '">'
            . '<input type="hidden" name="access_token" value="' . $h($issued['token']) . '">'
            . '<input type="hidden" name="access_token_ttl" value="' . $h((string) ($issued['expires_at'] * 1000)) . '">'
            . '</form>'
            . '<iframe name="wopi-frame" id="wopi-frame" title="' . $h($title) . '" allow="clipboard-read; clipboard-write; fullscreen" allowfullscreen></iframe>'
            . '<script>(function(){'
            . 'var origin=' . $js($editorOrigin) . ',detail=' . $js($detailUrl) . ';'
            . 'var frame=document.getElementById("wopi-frame");'
            . 'window.addEventListener("message",function(e){'
            . 'if(e.origin!==origin||typeof e.data!=="string")return;'
            . 'var msg;try{msg=JSON.parse(e.data);}catch(x){return;}'
            . 'if(msg.MessageId==="App_LoadingStatus"&&msg.Values&&msg.Values.Status==="Frame_Ready"){'
            . 'frame.contentWindow.postMessage(JSON.stringify({MessageId:"Host_PostmessageReady",SendTime:Date.now(),Values:{}}),origin);}'
            . 'if(msg.MessageId==="UI_Close"){'
            . 'if(window.opener){window.close();}else{location.href=detail;}}'
            . '});'
            . 'document.getElementById("wopi-form").submit();'
            . '})();</script>'
            . '</body></html>';
    }

    /**
     * この画面だけ、編集サーバーを iframe で開き、フォームを送れるようにする
     */
    private function sendCsp(string $actionUrl): void
    {
        $origin = Documents_OnlineEditor::origin($actionUrl);
        $header = Vtiger_Response::buildCSPHeader();
        if ($origin !== '') {
            $header = (string) preg_replace('/frame-src ([^;]*)/', 'frame-src $1 ' . $origin, $header, 1);
            $header = (string) preg_replace('/form-action ([^;]*)/', 'form-action $1 ' . $origin, $header, 1);
        }
        header($header, true);
        header('Referrer-Policy: no-referrer', true);
        header('Cache-Control: private, no-store', true);
    }

    private function renderMessage(string $message): void
    {
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</title></head><body><p>'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></body></html>';
    }

    /**
     * @param mixed $value
     */
    private static function stringValue($value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
