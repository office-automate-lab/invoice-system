# 見積書・請求書・領収書 自動作成システム

[![テスト](https://github.com/office-automate-lab/invoice-system/actions/workflows/test.yml/badge.svg)](https://github.com/office-automate-lab/invoice-system/actions/workflows/test.yml)

見積書を作れば、ボタン 1 つで請求書・納品書に変換でき、入金を登録すると領収書まで作れる Web システムです。
個人事業主と小規模事業者での利用を想定した、自主制作のポートフォリオ作品です (PHP 8 / MySQL / Docker)。

![ダッシュボード](docs/images/dashboard.jpg)

> 掲載しているデータ、会社名、取引先、登録番号はすべて架空です。

## 主な機能

- **4 種類の書類**: 見積書・請求書・納品書・領収書。下書き保存 → 発行で番号を自動採番 (`INV-2026-0001` など)
- **変換と複製**: 見積書 → 請求書・納品書、入金済みの請求書 → 領収書。毎月の請求は複製で作成
- **消費税の計算**: 10% と 8% (軽減税率) の混在、税抜/税込単価、切り捨て/四捨五入/切り上げ。**税率ごとに 1 回だけ端数処理** (インボイス制度のルール)
- **PDF**: A4、日本語フォント埋め込み、明細が多いときは自動で改ページ、ロゴ・印影、登録番号、税率ごとの対象額と消費税
- **入金管理**: 分割入金、未入金・一部入金・期限超過・入金済みの自動判定、未回収の一覧
- **ダッシュボード**: 今月の請求額・入金額、未入金額、期限超過、月別売上グラフ、取引先別ランキング
- **取引先・商品**: 登録・検索・取引履歴。商品名を入れると単価と税率が自動で入る
- **使いやすさ**: 入力中のリアルタイム計算、エラー箇所の表示、検索・絞り込み、CSV 出力、ライト/ダークモード、スマートフォン対応
- **安全対策**: ログイン (試行回数の制限)、パスワードのハッシュ化、SQL インジェクション・XSS・CSRF 対策、アップロード画像の検査、事業者ごとのデータ分離

機能の一覧と確認状況は [docs/機能一覧.md](docs/機能一覧.md) にあります。

## 画面

| 請求書の作成 (入力中に自動計算) | 書類一覧 (検索・絞り込み) |
|---|---|
| ![請求書の作成](docs/images/document-form.jpg) | ![書類一覧](docs/images/documents.jpg) |
| **入金管理** | **取引先 (取引履歴)** |
| ![入金管理](docs/images/payments.jpg) | ![取引先](docs/images/client.jpg) |
| **入力エラーの表示** | **ダークモード** |
| ![入力エラー](docs/images/validation.jpg) | ![ダークモード](docs/images/dashboard-dark.jpg) |

<img src="docs/images/mobile.jpg" alt="スマートフォン表示" width="260">

## 帳票 (PDF)

| 請求書 (10% と 8% の混在) | 明細 75 行の請求書 (3 ページ目) | 領収書 |
|---|---|---|
| ![請求書](docs/images/pdf-invoice.png) | ![改ページ](docs/images/pdf-page3.png) | ![領収書](docs/images/pdf-receipt.png) |

生成した PDF は [samples/pdf](samples/pdf) にあります (見積書、請求書、納品書、領収書、改ページ、税込単価・四捨五入、下書きと取消の透かし の 8 種類)。

## 起動方法 (Docker)

```bash
git clone https://github.com/office-automate-lab/invoice-system.git
cd invoice-system
cp .env.example .env      # DB のパスワードを変更してください
docker compose up -d --build
```

http://localhost:8080 を開き、下のデモ用アカウントでログインします。初回は依存パッケージの導入とサンプルデータの投入に数分かかります。

> この手順での起動とテストは、GitHub Actions (Linux) で変更のたびに自動で確認しています (上のバッジ)。Windows / Mac の Docker Desktop では確認していません。
> Docker を使わない起動方法は [docs/環境構築手順書.md](docs/環境構築手順書.md) にあります。

### デモ用アカウント

| メールアドレス | パスワード | 権限 |
|---|---|---|
| `admin@example.com` | `demo-pass-2026` | 管理者 (すべての機能) |
| `staff@example.com` | `demo-pass-2026` | 一般 (自社情報・ユーザー管理は不可) |
| `other@example.com` | `demo-pass-2026` | 別の事業者の管理者 (データが分離されていることの確認用) |

デモ用です。本番で使う場合はサンプルデータを入れず (`.env` の `AUTO_SEED=0`)、自分のアカウントを作ってください。

## 設計で重視したこと

- **金額は整数で計算する。** 単価・数量は 100 倍した整数で持ち、浮動小数点の誤差 (`1.15 × 100 = 114.999…`) が起きないようにしました。
- **画面とサーバーで計算がずれない。** 入力中の表示 (JavaScript) とサーバーの計算 (PHP) を、同じ期待値ファイル [`tests/fixtures/tax-cases.json`](tests/fixtures/tax-cases.json) でテストしています。
- **発行した書類は変わらない。** 発行後は編集できず、発行時点の自社・取引先情報を保存します。住所や登録番号を後で変えても、過去の請求書は発行時のままです。取り消した番号は欠番として残ります。
- **お金が合わなくなる操作を防ぐ。** 未入金額を超える入金、入金がある請求書の取消、未入金の請求書からの領収書作成はできません。
- **フレームワークを使わない。** 依存は mPDF (PDF 生成) だけです。納品先での保守や監査で、読むべきコードを少なくするためです。

## 技術構成

| 分類 | 使用技術 |
|---|---|
| サーバー | PHP 8.2 以上 (確認は 8.3)、PDO、GD |
| データベース | MySQL 8.0 (utf8mb4) |
| PDF | mPDF 8、BIZ UDPゴシック |
| 画面 | HTML5 / CSS3 / JavaScript (ライブラリなし) |
| テスト | PHPUnit 11、smalot/pdfparser、Node.js の test runner |
| 実行環境 | Docker Compose (PHP 8.3 + Apache、MySQL 8.0) |

構成は [docs/設計書.md](docs/設計書.md)、テーブルは [docs/ER図.md](docs/ER図.md) を参照してください。

## 検証状況

| 項目 | 状況 |
|---|---|
| 自動テスト | 単体・結合・PDF 132 件、E2E (HTTP 経由) 3 件、JavaScript 36 件。Docker Compose 上と Windows 上の両方ですべて成功 |
| ブラウザでの通し操作 | 架空の取引先を登録 → 見積書 → 請求書 → 一部入金 → 残額入金 → 領収書まで確認 |
| 税計算・端数処理・改ページ・不正な入力 | 自動テストと画面・PDF の目視で確認 |
| Docker Compose での起動 | GitHub Actions (Linux) で起動からテストまで自動確認。Windows / Mac の Docker Desktop は**未確認** |
| ブラウザ上の PDF プレビュー表示 | **未確認** (確認に使ったブラウザが PDF を表示できないため。PDF ファイル自体は目視済み) |

実行した結果は [docs/テスト結果.md](docs/テスト結果.md) にあります。

## ドキュメント

| 文書 | 内容 |
|---|---|
| [操作マニュアル](docs/操作マニュアル.md) | 利用者向けの使い方 |
| [環境構築手順書](docs/環境構築手順書.md) | Docker での起動、Docker を使わない起動、環境変数 |
| [機能一覧](docs/機能一覧.md) | 機能と確認状況 |
| [設計書](docs/設計書.md) | 構成、業務ルール、税計算、セキュリティ |
| [ER 図](docs/ER図.md) | テーブル定義 (DB 定義の正本は [database/schema.sql](database/schema.sql)) |
| [テスト仕様書](docs/テスト仕様書.md) / [テスト結果](docs/テスト結果.md) | テストの観点と実行結果 |
| [開発計画](docs/開発計画.md) / [進捗](PROGRESS.md) | 作業の順序と記録 |
| [ポートフォリオ紹介文](docs/ポートフォリオ紹介文.md) | 掲載用の紹介文 |

## 開発者向け

```bash
docker compose exec app composer test        # 単体・結合・PDF
docker compose exec app composer test:e2e    # HTTP 経由の通しテスト (デモ用 DB にデータが増えます)
node --test tests/js/calc.test.cjs           # 画面の計算
docker compose exec -u www-data app php bin/seed.php --fresh   # サンプルデータを入れ直す (Web サーバーと同じユーザーで実行)
docker compose exec app php bin/generate-sample-pdfs.php    # samples/pdf を作り直す
```

```text
public/        入口 (index.php) と CSS・JavaScript
src/Core/      ルーター、セッション、CSRF、入力検査など
src/Domain/    税計算、書類の種類・状態、入力の検査
src/Repository/ SQL (すべてプリペアドステートメント)
src/Service/   発行・変換・入金などの業務処理 (トランザクション)
src/Controller/ 画面ごとの処理
src/Pdf/       PDF の生成
templates/     画面と帳票のテンプレート
database/      テーブル定義
tests/         Unit / Integration / Pdf / E2E / js
```

## 制限と未実装

- メール送信機能はありません (PDF をダウンロードして送付します)
- 事業者 (テナント) を画面から追加する機能はありません
- 消費税率は 10% / 8% / 対象外 の 3 種類です
- 電子帳簿保存法の要件 (検索機能の要件、タイムスタンプなど)、外貨、源泉徴収には対応していません
- 税務上の妥当性について、税理士などの確認は受けていません

## ライセンス

未設定です。利用や改変を希望する場合は、作者へご連絡ください。
