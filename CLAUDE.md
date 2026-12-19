# CLAUDE.md — 開発方針

中小企業・個人事業主向け「見積書・請求書・領収書自動作成システム」(PHP 8 / MySQL / mPDF / Docker Compose)。
副業案件獲得用のポートフォリオとして GitHub で公開する。将来の顧客納品・製品販売にも使える品質を基準に判断すること。

## 絶対に守ること

1. **GitHub への公開 (remote 追加・push・リポジトリ作成) は、必ずユーザーの確認後に行う。**
2. 認証情報・個人情報・社名・メールアドレス・ローカルパスをコミットしない。`.env` はコミットしない (`.env.example` のみ)。
   コミット作者は GitHub のユーザー名と非公開用アドレス (noreply) を使う (リポジトリ単位の `git config` で設定済み)。
3. データはすべて**架空**。実在しそうな社名・個人名・登録番号を使わない。適格請求書発行事業者登録番号は架空と明記する。
4. 未実装・未検証の項目は README / `docs/テスト結果.md` に隠さず書く。テスト結果は実際に実行した出力だけを書く。

## 構成

| パス | 役割 |
|---|---|
| `public/` | 公開ディレクトリ。`index.php` (フロントコントローラー) と CSS/JS だけを置く |
| `src/Core/` | ルーター・DB・セッション・CSRF・バリデーション・アップロード等の共通部品 |
| `src/Domain/` | 税計算 (`TaxCalculator`)・書類種別・入金ステータスなど、DB に依存しない業務ロジック |
| `src/Repository/` | SQL はここだけに書く。すべてプリペアドステートメント、すべて `organization_id` で絞る |
| `src/Controller/` | 画面ごとの処理 |
| `src/Pdf/` | mPDF による帳票出力 |
| `templates/` | 画面テンプレート (PHP)。出力は必ず `e()` でエスケープ |
| `database/` | `schema.sql` (DB 定義)、`docker-init/` (初回起動時に実行) |
| `bin/` | シード投入・サンプル PDF 生成などの CLI |
| `tests/` | PHPUnit (Unit / Integration / E2E) と Node の計算ロジックテスト |
| `docs/` | 設計書・ER 図・機能一覧・テスト仕様書・テスト結果・マニュアル・紹介文 |
| `samples/pdf/` | サンプル PDF 一式 (生成物だがダウンロード用にコミットする) |

## コマンド

```powershell
docker compose up -d --build                 # 起動 (http://localhost:8080)
docker compose exec app composer install
docker compose exec app php bin/seed.php     # サンプルデータ投入
docker compose exec app composer test        # 全テスト
node --test tests/js/calc.test.cjs           # JS 側の金額計算テスト
```

## 実装ルール

- **金額計算はすべて整数演算** (単価は 0.01 円単位、数量は 0.01 単位の整数に変換)。浮動小数点で金額を扱わない。
- 税計算のロジックは `src/Domain/TaxCalculator.php` と `public/assets/js/calc.js` の 2 か所だけ。両者は `tests/fixtures/tax-cases.json` の同じテストケースで検証する。
- 消費税は「1 書類につき税率ごとに 1 回端数処理」(インボイス制度の要件)。行ごとに税を丸めない。
- 発行済み書類は編集・削除できない (取消のみ)。書類番号は**発行時に**採番し、欠番を出さない。
- 発行時に自社情報・取引先情報をスナップショット保存し、後から設定を変えても発行済み書類の内容は変わらない。
- SQL は Repository に集約し、すべての取得・更新で `organization_id` を条件に入れる (他事業者の書類は 404)。
- POST はすべて CSRF トークン必須。HTML 出力はすべて `e()`。インラインスクリプトは書かない (CSP で禁止)。
- 設定値・接続情報は環境変数から読む (`src/Core/Config.php`)。
- 色: ネイビー/ブルー基調。ライト/ダーク両対応 (CSS 変数)。
- 増減・マイナスは `-` で書く。日本の会計で ▲ はマイナスを意味するので矢印記号は使わない。

## 進め方

機能単位で「実装 → テスト → コミット」。コミット後に `PROGRESS.md` を更新する。
コミットメッセージは日本語、`feat:` `fix:` `test:` `docs:` の接頭辞を付ける。
