<?php

declare(strict_types=1);

namespace Tests\Unit\PBXManager\Callbacks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * R1: PBX コールバックの署名検証の回帰テスト。
 *
 * - 秘密鍵が未設定（PBX ゲートウェイ未設定）のときは、署名なしでも通さない
 * - "0e…" 形式の数値文字列同士のような、緩い比較で一致する値を通さない
 * - 署名が文字列でない（配列など）場合は通さない
 * - 秘密鍵の生成は推測されない乱数で行う
 */
final class ValidateRequestTest extends TestCase
{
    private object $callbacks;

    protected function setUp(): void
    {
        parent::setUp();
        // callbacks/PBXManager.php は読み込むと実行されるため、クラス定義だけを取り出して評価する
        if (!class_exists('PBXManager_PBXManager_Callbacks', false)) {
            $source = (string) file_get_contents('modules/PBXManager/callbacks/PBXManager.php');
            self::assertSame(1, preg_match('/^class PBXManager_PBXManager_Callbacks \{.*?^\}$/ms', $source, $m));
            eval($m[0]);
        }
        $this->callbacks = new \PBXManager_PBXManager_Callbacks();
    }

    /**
     * @param mixed $signature
     */
    private function request($signature): object
    {
        return new class ($signature) {
            /** @var mixed */
            private $signature;

            /** @param mixed $signature */
            public function __construct($signature)
            {
                $this->signature = $signature;
            }

            /** @return mixed */
            public function get(string $key)
            {
                return $key === 'vtigersignature' ? $this->signature : null;
            }
        };
    }

    /**
     * @return array<string, array{mixed, mixed}>
     */
    public static function rejectedProvider(): array
    {
        return [
            '秘密鍵が null（ゲートウェイ未設定）+ 署名なし' => [null, null],
            '秘密鍵が空文字 + 署名なし' => ['', null],
            '秘密鍵が空文字 + 空の署名' => ['', ''],
            '秘密鍵が null + 空の署名' => [null, ''],
            '秘密鍵が配列' => [['x'], 'x'],
            '署名なし' => ['abc123', null],
            '署名が空文字' => ['abc123', ''],
            '署名が違う' => ['abc123', 'abc124'],
            '署名が配列' => ['abc123', ['abc123']],
            '0e 形式の数値文字列同士（緩い比較では一致）' => ['0e123456', '0e654321'],
            '数値表記が等しい文字列（1e1 と 10）' => ['1e1', '10'],
        ];
    }

    /**
     * @param mixed $secretKey
     * @param mixed $signature
     */
    #[DataProvider('rejectedProvider')]
    public function testRejects($secretKey, $signature): void
    {
        self::assertFalse($this->callbacks->validateRequest($secretKey, $this->request($signature)));
    }

    public function testAcceptsMatchingSignature(): void
    {
        self::assertTrue($this->callbacks->validateRequest('abc123', $this->request('abc123')));
        // JSON の数値として保存された鍵も、文字列として一致すれば通る
        self::assertTrue($this->callbacks->validateRequest(12345, $this->request('12345')));
    }

    public function testGeneratedSecretKeyIsRandomHex(): void
    {
        require_once 'modules/PBXManager/models/Server.php';
        $keys = [];
        for ($i = 0; $i < 200; $i++) {
            $key = \PBXManager_Server_Model::generateVtigerSecretKey();
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $key);
            $keys[$key] = true;
        }
        self::assertCount(200, $keys);
    }
}
