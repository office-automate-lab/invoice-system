# ER 図

定義の正本は [`database/schema.sql`](../database/schema.sql)。GitHub 上では下の図が描画されます。

```mermaid
erDiagram
    organizations ||--o{ users : "所属"
    organizations ||--|| company_profiles : "自社情報"
    organizations ||--o{ clients : ""
    organizations ||--o{ items : ""
    organizations ||--o{ documents : ""
    organizations ||--o{ document_sequences : "採番"
    organizations ||--o{ payments : ""
    clients ||--o{ documents : "宛先"
    users ||--o{ documents : "作成者"
    documents ||--o{ document_lines : "明細"
    documents ||--o{ document_tax_summaries : "税率ごとの集計"
    documents ||--o{ payments : "入金 (請求書のみ)"
    documents |o--o{ documents : "変換元・複製元"
    items |o--o{ document_lines : "商品から入力"

    organizations {
        int id PK
        varchar name
    }
    users {
        int id PK
        int organization_id FK
        varchar email UK
        varchar password_hash "bcrypt"
        enum role "admin / member"
        smallint failed_login_count
        datetime locked_until
    }
    company_profiles {
        int organization_id PK, FK
        varchar company_name
        varchar trade_name "屋号"
        varchar registration_number "T+13桁"
        tinyint show_registration_number
        tinyint show_tax_breakdown
        varchar bank_name
        varchar logo_path
        varchar seal_path
        enum rounding_mode "floor / round / ceil"
        enum price_mode "exclusive / inclusive"
        smallint payment_terms_days
    }
    clients {
        int id PK
        int organization_id FK
        varchar name
        varchar name_kana
        enum honorific "御中 / 様"
        varchar postal_code
        varchar address1
        varchar tel
        varchar email
    }
    items {
        int id PK
        int organization_id FK
        varchar code
        varchar name
        decimal unit_price "12,2"
        tinyint tax_rate "10 / 8 / 0"
        tinyint is_active
    }
    documents {
        int id PK
        int organization_id FK
        enum doc_type "quote / invoice / delivery / receipt"
        varchar doc_number UK "発行時に採番"
        enum status "draft / issued / canceled"
        int client_id FK
        date issue_date
        date due_date "請求書"
        date valid_until "見積書"
        decimal subtotal
        decimal tax_total
        decimal total
        decimal paid_amount
        int source_document_id FK
        json company_snapshot "発行時点"
        json client_snapshot "発行時点"
    }
    document_lines {
        int id PK
        int document_id FK
        smallint line_no
        int item_id FK
        varchar description
        decimal quantity "9,2"
        decimal unit_price "12,2"
        tinyint tax_rate
        decimal amount "端数処理後"
    }
    document_tax_summaries {
        int document_id PK, FK
        tinyint tax_rate PK
        decimal taxable_amount
        decimal tax_amount
    }
    document_sequences {
        int organization_id PK, FK
        enum doc_type PK
        smallint year PK
        int last_number
    }
    payments {
        int id PK
        int organization_id FK
        int document_id FK
        date paid_on
        decimal amount
        enum method "bank / cash / card / other"
    }
```

## 補足

- **organization_id** がデータの分離単位。すべての検索・更新はこの値で絞り込む (他事業者の書類は 404)。
- **doc_number** は `(organization_id, doc_number)` で一意。`document_sequences` を行ロックして採番する。
- **paid_amount** は `payments` の合計を書類側に保持したもの (一覧で毎回集計しないため)。入金の登録・削除のたびにトランザクション内で更新する。
- **company_snapshot / client_snapshot** は発行時の自社・取引先情報。発行後に設定を変えても PDF は変わらない。
- 入金ステータス (未入金・一部入金・入金済み・期限超過) は保存せず、`total` `paid_amount` `due_date` と今日の日付から表示時に判定する。
