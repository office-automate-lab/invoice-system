-- 見積書・請求書・領収書自動作成システム データベース定義 (MySQL 8.0)
-- 文字コード: utf8mb4。金額は円単位の整数 (DECIMAL(15,0))、単価・数量は小数 2 桁まで。
-- bin/migrate.php から実行する。何度実行しても既存データは消えない (IF NOT EXISTS)。

CREATE TABLE IF NOT EXISTS organizations (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL COMMENT '事業者名 (内部管理用)',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='事業者 (データの分離単位)';

CREATE TABLE IF NOT EXISTS users (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id      INT UNSIGNED NOT NULL,
    email                VARCHAR(190) NOT NULL,
    password_hash        VARCHAR(255) NOT NULL,
    name                 VARCHAR(50)  NOT NULL,
    role                 ENUM('admin','member') NOT NULL DEFAULT 'member',
    failed_login_count   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until         DATETIME NULL,
    last_login_at        DATETIME NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    CONSTRAINT fk_users_org FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='ログインユーザー';

CREATE TABLE IF NOT EXISTS company_profiles (
    organization_id              INT UNSIGNED PRIMARY KEY,
    company_name                 VARCHAR(100) NOT NULL DEFAULT '' COMMENT '会社名',
    trade_name                   VARCHAR(100) NOT NULL DEFAULT '' COMMENT '屋号',
    representative               VARCHAR(50)  NOT NULL DEFAULT '' COMMENT '代表者名',
    postal_code                  VARCHAR(8)   NOT NULL DEFAULT '',
    address1                     VARCHAR(150) NOT NULL DEFAULT '',
    address2                     VARCHAR(150) NOT NULL DEFAULT '',
    tel                          VARCHAR(20)  NOT NULL DEFAULT '',
    fax                          VARCHAR(20)  NOT NULL DEFAULT '',
    email                        VARCHAR(190) NOT NULL DEFAULT '',
    website                      VARCHAR(190) NOT NULL DEFAULT '',
    registration_number          VARCHAR(14)  NOT NULL DEFAULT '' COMMENT '適格請求書発行事業者登録番号 (T+13桁)',
    show_registration_number     TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '帳票に登録番号を表示',
    show_tax_breakdown           TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '税率ごとの区分集計を表示',
    show_reduced_rate_mark       TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '軽減税率対象に ※ を表示',
    bank_name                    VARCHAR(50)  NOT NULL DEFAULT '',
    bank_branch                  VARCHAR(50)  NOT NULL DEFAULT '',
    bank_account_type            VARCHAR(10)  NOT NULL DEFAULT '普通',
    bank_account_number          VARCHAR(10)  NOT NULL DEFAULT '',
    bank_account_holder          VARCHAR(100) NOT NULL DEFAULT '' COMMENT '口座名義 (カナ)',
    logo_path                    VARCHAR(100) NULL COMMENT 'storage/uploads からの相対パス',
    seal_path                    VARCHAR(100) NULL,
    rounding_mode                ENUM('floor','round','ceil') NOT NULL DEFAULT 'floor' COMMENT '端数処理',
    price_mode                   ENUM('exclusive','inclusive') NOT NULL DEFAULT 'exclusive' COMMENT '既定の単価表示 (税抜/税込)',
    payment_terms_days           SMALLINT UNSIGNED NOT NULL DEFAULT 30 COMMENT '支払期限 (発行日からの日数)',
    quote_valid_days             SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    default_note                 TEXT NULL COMMENT '請求書の備考の初期値',
    updated_at                   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_company_org FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='自社情報';

CREATE TABLE IF NOT EXISTS clients (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id  INT UNSIGNED NOT NULL,
    name             VARCHAR(100) NOT NULL COMMENT '取引先名',
    name_kana        VARCHAR(100) NOT NULL DEFAULT '',
    honorific        ENUM('御中','様') NOT NULL DEFAULT '御中',
    department       VARCHAR(100) NOT NULL DEFAULT '',
    contact_person   VARCHAR(50)  NOT NULL DEFAULT '',
    postal_code      VARCHAR(8)   NOT NULL DEFAULT '',
    address1         VARCHAR(150) NOT NULL DEFAULT '',
    address2         VARCHAR(150) NOT NULL DEFAULT '',
    tel              VARCHAR(20)  NOT NULL DEFAULT '',
    email            VARCHAR(190) NOT NULL DEFAULT '',
    note             TEXT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_clients_org_name (organization_id, name_kana),
    CONSTRAINT fk_clients_org FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='取引先';

CREATE TABLE IF NOT EXISTS items (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id  INT UNSIGNED NOT NULL,
    code             VARCHAR(30)  NOT NULL DEFAULT '' COMMENT '商品コード',
    name             VARCHAR(200) NOT NULL,
    unit             VARCHAR(10)  NOT NULL DEFAULT '式',
    unit_price       DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax_rate         TINYINT UNSIGNED NOT NULL DEFAULT 10 COMMENT '10 / 8 / 0',
    note             VARCHAR(200) NOT NULL DEFAULT '',
    is_active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_items_org (organization_id, is_active),
    CONSTRAINT fk_items_org FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品・サービス';

CREATE TABLE IF NOT EXISTS documents (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id      INT UNSIGNED NOT NULL,
    doc_type             ENUM('quote','invoice','delivery','receipt') NOT NULL,
    doc_number           VARCHAR(20) NULL COMMENT '発行時に採番。下書きは NULL',
    status               ENUM('draft','issued','canceled') NOT NULL DEFAULT 'draft',
    client_id            INT UNSIGNED NOT NULL,
    title                VARCHAR(200) NOT NULL DEFAULT '' COMMENT '件名',
    issue_date           DATE NOT NULL,
    due_date             DATE NULL COMMENT '請求書: 支払期限',
    valid_until          DATE NULL COMMENT '見積書: 有効期限',
    delivery_date        DATE NULL COMMENT '納品書: 納品日',
    receipt_purpose      VARCHAR(100) NOT NULL DEFAULT '' COMMENT '領収書: 但し書き',
    price_mode           ENUM('exclusive','inclusive') NOT NULL DEFAULT 'exclusive',
    rounding_mode        ENUM('floor','round','ceil') NOT NULL DEFAULT 'floor',
    subtotal             DECIMAL(15,0) NOT NULL DEFAULT 0 COMMENT '税抜合計',
    tax_total            DECIMAL(15,0) NOT NULL DEFAULT 0,
    total                DECIMAL(15,0) NOT NULL DEFAULT 0 COMMENT '税込合計',
    paid_amount          DECIMAL(15,0) NOT NULL DEFAULT 0 COMMENT '入金合計 (payments の合計を保持)',
    notes                TEXT NULL COMMENT '備考',
    source_document_id   INT UNSIGNED NULL COMMENT '変換元・複製元',
    company_snapshot     JSON NULL COMMENT '発行時点の自社情報',
    client_snapshot      JSON NULL COMMENT '発行時点の取引先情報',
    created_by           INT UNSIGNED NOT NULL,
    issued_at            DATETIME NULL,
    canceled_at          DATETIME NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_documents_number (organization_id, doc_number),
    KEY idx_documents_list (organization_id, doc_type, status, issue_date),
    KEY idx_documents_client (organization_id, client_id),
    KEY idx_documents_due (organization_id, due_date),
    CONSTRAINT fk_documents_org    FOREIGN KEY (organization_id) REFERENCES organizations(id),
    CONSTRAINT fk_documents_client FOREIGN KEY (client_id) REFERENCES clients(id),
    CONSTRAINT fk_documents_source FOREIGN KEY (source_document_id) REFERENCES documents(id) ON DELETE SET NULL,
    CONSTRAINT fk_documents_user   FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='書類 (見積書・請求書・納品書・領収書)';

CREATE TABLE IF NOT EXISTS document_lines (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id   INT UNSIGNED NOT NULL,
    line_no       SMALLINT UNSIGNED NOT NULL,
    item_id       INT UNSIGNED NULL,
    description   VARCHAR(200) NOT NULL,
    quantity      DECIMAL(9,2) NOT NULL,
    unit          VARCHAR(10)  NOT NULL DEFAULT '',
    unit_price    DECIMAL(12,2) NOT NULL,
    tax_rate      TINYINT UNSIGNED NOT NULL,
    amount        DECIMAL(15,0) NOT NULL COMMENT '端数処理後の明細金額',
    UNIQUE KEY uq_lines_no (document_id, line_no),
    CONSTRAINT fk_lines_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_lines_item     FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='書類明細';

CREATE TABLE IF NOT EXISTS document_tax_summaries (
    document_id      INT UNSIGNED NOT NULL,
    tax_rate         TINYINT UNSIGNED NOT NULL,
    taxable_amount   DECIMAL(15,0) NOT NULL COMMENT '税率別の対象額 (税抜)',
    tax_amount       DECIMAL(15,0) NOT NULL COMMENT '税率別の消費税額 (端数処理後)',
    PRIMARY KEY (document_id, tax_rate),
    CONSTRAINT fk_taxsum_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='税率ごとの区分集計';

CREATE TABLE IF NOT EXISTS document_sequences (
    organization_id  INT UNSIGNED NOT NULL,
    doc_type         ENUM('quote','invoice','delivery','receipt') NOT NULL,
    year             SMALLINT UNSIGNED NOT NULL,
    last_number      INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (organization_id, doc_type, year),
    CONSTRAINT fk_seq_org FOREIGN KEY (organization_id) REFERENCES organizations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='書類番号の採番';

CREATE TABLE IF NOT EXISTS payments (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_id  INT UNSIGNED NOT NULL,
    document_id      INT UNSIGNED NOT NULL COMMENT '請求書',
    paid_on          DATE NOT NULL COMMENT '入金日',
    amount           DECIMAL(15,0) NOT NULL,
    method           ENUM('bank','cash','card','other') NOT NULL DEFAULT 'bank',
    note             VARCHAR(200) NOT NULL DEFAULT '',
    created_by       INT UNSIGNED NOT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_payments_org_date (organization_id, paid_on),
    CONSTRAINT fk_payments_org      FOREIGN KEY (organization_id) REFERENCES organizations(id),
    CONSTRAINT fk_payments_document FOREIGN KEY (document_id) REFERENCES documents(id),
    CONSTRAINT fk_payments_user     FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='入金';
