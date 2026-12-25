-- ============================================================================
-- RT/RW DIGITAL — DATABASE SCHEMA v1.5
-- Target: MySQL 8.0.16+ (InnoDB, utf8mb4)
-- Charset/collation chosen for broad MySQL/MariaDB compatibility.
-- Generated as a technical-design baseline; review before production migration.
-- ============================================================================
-- Recommended setup (run separately with an appropriately privileged account):
-- CREATE DATABASE rt_rw_digital CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE rt_rw_digital;
-- SET time_zone = '+00:00';
--
-- MONEY: integer rupiah (BIGINT UNSIGNED); never use FLOAT.
-- NIK/KK: store ciphertext + keyed HMAC blind index; do not store plaintext.
-- FILES: path must point outside public web root; access through authorized API.
-- ROLE/SCOPE enforcement must also be implemented in Laravel Policies.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- 1. WILAYAH, RUMAH, KK, PENDUDUK
CREATE TABLE rws (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(20) NOT NULL,
    name VARCHAR(100) NOT NULL,
    village_name VARCHAR(120) NULL,
    subdistrict_name VARCHAR(120) NULL,
    regency_name VARCHAR(120) NULL,
    province_name VARCHAR(120) NULL,
    address TEXT NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(190) NULL,
    logo_file_id BIGINT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rws_code (code),
    KEY idx_rws_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_number VARCHAR(10) NOT NULL,
    name VARCHAR(100) NULL,
    address_description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rts_rw_number (rw_id, rt_number),
    KEY idx_rts_rw_active (rw_id, is_active),
    CONSTRAINT fk_rts_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE houses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rt_id BIGINT UNSIGNED NOT NULL,
    house_code VARCHAR(40) NULL,
    street_name VARCHAR(150) NULL,
    house_number VARCHAR(30) NULL,
    block_name VARCHAR(30) NULL,
    address_detail TEXT NULL,
    occupancy_status VARCHAR(30) NOT NULL DEFAULT 'occupied',
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_houses_rt_code (rt_id, house_code),
    KEY idx_houses_rt_status (rt_id, occupancy_status),
    CONSTRAINT fk_houses_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE households (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NOT NULL,
    house_id BIGINT UNSIGNED NULL,
    kk_number_ciphertext TEXT NULL,
    kk_number_hmac BINARY(32) NULL,
    head_resident_id BIGINT UNSIGNED NULL,
    household_status VARCHAR(30) NOT NULL DEFAULT 'active',
    address_override TEXT NULL,
    moved_in_at DATE NULL,
    moved_out_at DATE NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_households_rw_kk_hmac (rw_id, kk_number_hmac),
    KEY idx_households_rt_status (rt_id, household_status),
    KEY idx_households_house (house_id),
    KEY idx_households_head (head_resident_id),
    CONSTRAINT fk_households_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_households_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_households_house FOREIGN KEY (house_id) REFERENCES houses(id) ON DELETE SET NULL,
    CONSTRAINT chk_households_status CHECK (household_status IN ('active','inactive','moved_out','archived'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE residents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NULL COMMENT 'Nullable during import/cleanup so DCC can identify unlinked residents',
    nik_ciphertext TEXT NULL,
    nik_hmac BINARY(32) NULL,
    full_name VARCHAR(160) NOT NULL,
    gender CHAR(1) NULL,
    birth_place VARCHAR(100) NULL,
    birth_date DATE NULL,
    marital_status VARCHAR(30) NULL,
    occupation VARCHAR(120) NULL,
    relationship_to_head VARCHAR(40) NULL,
    phone_ciphertext TEXT NULL,
    phone_hmac BINARY(32) NULL,
    resident_status VARCHAR(30) NOT NULL DEFAULT 'active',
    is_household_head TINYINT(1) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_residents_rw_nik_hmac (rw_id, nik_hmac),
    KEY idx_residents_household (household_id),
    KEY idx_residents_name (full_name),
    KEY idx_residents_status (resident_status),
    KEY idx_residents_birth_date (birth_date),
    CONSTRAINT fk_residents_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_residents_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT chk_residents_gender CHECK (gender IS NULL OR gender IN ('L','P')),
    CONSTRAINT chk_residents_status CHECK (resident_status IN ('active','temporary','contract','moved_out','deceased','inactive'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE households
    ADD CONSTRAINT fk_households_head_resident
    FOREIGN KEY (head_resident_id) REFERENCES residents(id) ON DELETE SET NULL;

-- 2. AUTHENTICATION, ROLE, ORGANIZATION
CREATE TABLE roles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO roles (code, name, description) VALUES
('ketua_rw','Ketua RW','Administrator operasional tingkat RW'),
('sekretaris_rw','Sekretaris RW','Administrasi dan data tingkat RW'),
('bendahara_rw','Bendahara RW','Pengelola Kas RW dan rekonsiliasi'),
('ketua_rt','Ketua RT','Pengurus dan pemberi persetujuan tingkat RT'),
('sekretaris_rt','Sekretaris RT','Administrasi tingkat RT'),
('bendahara_rt','Bendahara RT','Pengelola Kas RT dan pembayaran warga'),
('petugas_keamanan','Petugas Keamanan','Petugas ronda dan laporan keamanan'),
('warga','Warga','Akun utama rumah tangga/KK');

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_id BIGINT UNSIGNED NULL,
    username VARCHAR(60) NULL,
    phone_ciphertext TEXT NULL,
    phone_hmac BINARY(32) NULL,
    email VARCHAR(190) NULL,
    email_verified_at DATETIME NULL,
    password VARCHAR(255) NOT NULL,
    account_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    password_changed_at DATETIME NULL,
    failed_login_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    last_login_at DATETIME NULL,
    remember_token VARCHAR(100) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_household (household_id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_phone_hmac (phone_hmac),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_status (account_status),
    CONSTRAINT fk_users_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_users_status CHECK (account_status IN ('pending','active','suspended','disabled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    rw_id BIGINT UNSIGNED NULL,
    rt_id BIGINT UNSIGNED NULL,
    valid_from DATE NULL,
    valid_until DATE NULL,
    assignment_status VARCHAR(20) NOT NULL DEFAULT 'active',
    assigned_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_role_scope (user_id, role_id, rw_id, rt_id, assignment_status),
    KEY idx_user_roles_user_status (user_id, assignment_status),
    KEY idx_user_roles_rt (rt_id, assignment_status),
    KEY idx_user_roles_rw (rw_id, assignment_status),
    CONSTRAINT fk_user_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_user_roles_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT,
    CONSTRAINT fk_user_roles_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_user_roles_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_user_roles_assigned_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_user_roles_dates CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from),
    CONSTRAINT chk_user_roles_status CHECK (assignment_status IN ('active','ended','revoked'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kk_claims (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    claim_type VARCHAR(20) NOT NULL DEFAULT 'existing',
    requested_household_id BIGINT UNSIGNED NULL,
    requested_house_id BIGINT UNSIGNED NULL,
    active_household_id BIGINT UNSIGNED NULL COMMENT 'Unique lock for an existing KK claim; clear on rejection/withdrawal',
    active_claim_hmac BINARY(32) NULL COMMENT 'Unique HMAC lock for an active new/existing KK identity claim',
    requested_rt_id BIGINT UNSIGNED NOT NULL,
    requested_kk_ciphertext TEXT NULL,
    requested_kk_hmac BINARY(32) NULL,
    claimant_name VARCHAR(160) NOT NULL,
    proposed_address TEXT NULL,
    claimant_nik_ciphertext TEXT NULL,
    claimant_nik_hmac BINARY(32) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    review_notes TEXT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    approved_household_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kk_claims_active_household (active_household_id),
    UNIQUE KEY uq_kk_claims_active_hmac (active_claim_hmac),
    KEY idx_kk_claims_user_status (user_id, status),
    KEY idx_kk_claims_rt_status (requested_rt_id, status),
    KEY idx_kk_claims_kk_hmac (requested_kk_hmac),
    CONSTRAINT fk_kk_claims_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_kk_claims_requested_household FOREIGN KEY (requested_household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_kk_claims_requested_house FOREIGN KEY (requested_house_id) REFERENCES houses(id) ON DELETE SET NULL,
    CONSTRAINT fk_kk_claims_active_household FOREIGN KEY (active_household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_kk_claims_requested_rt FOREIGN KEY (requested_rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_kk_claims_approved_household FOREIGN KEY (approved_household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_kk_claims_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_kk_claim_type CHECK (claim_type IN ('existing','new_household')),
    CONSTRAINT chk_kk_claim_status CHECK (status IN ('pending','needs_revision','approved','rejected','withdrawn'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE organization_positions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    position_name VARCHAR(120) NOT NULL,
    scope_type VARCHAR(10) NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_positions_scope (rw_id, scope_type, rt_id, sort_order),
    CONSTRAINT fk_positions_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_positions_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT chk_positions_scope CHECK ((scope_type = 'rw' AND rt_id IS NULL) OR (scope_type = 'rt' AND rt_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE officer_terms (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    position_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    display_name VARCHAR(160) NOT NULL,
    term_start DATE NOT NULL,
    term_end DATE NULL,
    public_phone VARCHAR(30) NULL,
    photo_file_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_officer_terms_position (position_id, term_start, term_end),
    KEY idx_officer_terms_user (user_id),
    CONSTRAINT fk_officer_terms_position FOREIGN KEY (position_id) REFERENCES organization_positions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_officer_terms_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_officer_terms_dates CHECK (term_end IS NULL OR term_end >= term_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. FILE STORAGE, DOCUMENTS, EVENTS, SYSTEM, AUDIT, NOTIFICATION
CREATE TABLE stored_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    disk VARCHAR(40) NOT NULL DEFAULT 'private',
    storage_path VARCHAR(500) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    generated_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    extension VARCHAR(20) NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    sha256_hash BINARY(32) NULL,
    classification VARCHAR(30) NOT NULL DEFAULT 'internal',
    uploaded_by BIGINT UNSIGNED NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stored_files_path (disk, storage_path),
    KEY idx_stored_files_classification (classification, uploaded_at),
    KEY idx_stored_files_uploader (uploaded_by),
    CONSTRAINT fk_stored_files_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stored_files_classification CHECK (classification IN ('public','internal','personal','sensitive'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE rws ADD CONSTRAINT fk_rws_logo_file FOREIGN KEY (logo_file_id) REFERENCES stored_files(id) ON DELETE SET NULL;
ALTER TABLE officer_terms ADD CONSTRAINT fk_officer_terms_photo FOREIGN KEY (photo_file_id) REFERENCES stored_files(id) ON DELETE SET NULL;

CREATE TABLE resident_documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id BIGINT UNSIGNED NOT NULL,
    document_type VARCHAR(50) NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    document_date DATE NULL,
    notes TEXT NULL,
    uploaded_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_resident_documents_resident (resident_id, document_type),
    CONSTRAINT fk_resident_documents_resident FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE RESTRICT,
    CONSTRAINT fk_resident_documents_file FOREIGN KEY (file_id) REFERENCES stored_files(id) ON DELETE RESTRICT,
    CONSTRAINT fk_resident_documents_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE resident_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(20) NOT NULL,
    event_date DATE NOT NULL,
    origin_address TEXT NULL,
    destination_address TEXT NULL,
    destination_rt_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_resident_events_resident_date (resident_id, event_date),
    KEY idx_resident_events_type_date (event_type, event_date),
    CONSTRAINT fk_resident_events_resident FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE RESTRICT,
    CONSTRAINT fk_resident_events_destination_rt FOREIGN KEY (destination_rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_resident_events_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_resident_events_type CHECK (event_type IN ('birth','death','move_in','move_out'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE resident_documents
    ADD COLUMN resident_event_id BIGINT UNSIGNED NULL AFTER resident_id,
    ADD KEY idx_resident_documents_event (resident_event_id),
    ADD CONSTRAINT fk_resident_documents_event FOREIGN KEY (resident_event_id) REFERENCES resident_events(id) ON DELETE RESTRICT;

CREATE TABLE settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key VARCHAR(120) NOT NULL,
    setting_value TEXT NULL,
    value_type VARCHAR(20) NOT NULL DEFAULT 'string',
    is_secret TINYINT(1) NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_settings_key (setting_key),
    CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NULL,
    rt_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(100) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    before_data JSON NULL,
    after_data JSON NULL,
    ip_address VARBINARY(16) NULL,
    user_agent VARCHAR(500) NULL,
    request_id VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_user_time (user_id, created_at),
    KEY idx_audit_entity (entity_type, entity_id, created_at),
    KEY idx_audit_scope_time (rw_id, rt_id, created_at),
    CONSTRAINT fk_audit_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    notification_type VARCHAR(50) NOT NULL,
    title VARCHAR(180) NOT NULL,
    message TEXT NOT NULL,
    target_type VARCHAR(80) NULL,
    target_id BIGINT UNSIGNED NULL,
    priority VARCHAR(15) NOT NULL DEFAULT 'normal',
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_user_read (user_id, read_at, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_notifications_priority CHECK (priority IN ('low','normal','high','urgent'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Laravel framework support tables (session/cache/database queue/password reset).
CREATE TABLE password_reset_tokens (
    email VARCHAR(190) NOT NULL,
    token VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NULL,
    PRIMARY KEY (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sessions (
    id VARCHAR(255) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    payload LONGTEXT NOT NULL,
    last_activity INT NOT NULL,
    PRIMARY KEY (id),
    KEY idx_sessions_user (user_id),
    KEY idx_sessions_last_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cache (
    `key` VARCHAR(255) NOT NULL,
    value MEDIUMTEXT NOT NULL,
    expiration INT NOT NULL,
    PRIMARY KEY (`key`),
    KEY idx_cache_expiration (expiration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cache_locks (
    `key` VARCHAR(255) NOT NULL,
    owner VARCHAR(255) NOT NULL,
    expiration INT NOT NULL,
    PRIMARY KEY (`key`),
    KEY idx_cache_locks_expiration (expiration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    queue VARCHAR(255) NOT NULL,
    payload LONGTEXT NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL,
    reserved_at INT UNSIGNED NULL,
    available_at INT UNSIGNED NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_jobs_queue (queue)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_batches (
    id VARCHAR(255) NOT NULL,
    name VARCHAR(255) NOT NULL,
    total_jobs INT NOT NULL,
    pending_jobs INT NOT NULL,
    failed_jobs INT NOT NULL,
    failed_job_ids LONGTEXT NOT NULL,
    options MEDIUMTEXT NULL,
    cancelled_at INT NULL,
    created_at INT NOT NULL,
    finished_at INT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE failed_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid VARCHAR(255) NOT NULL,
    connection TEXT NOT NULL,
    queue TEXT NOT NULL,
    payload LONGTEXT NOT NULL,
    exception LONGTEXT NOT NULL,
    failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_failed_jobs_uuid (uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. CASH ACCOUNTS, DUES, PAYMENTS, TRANSFERS, REPORTING
CREATE TABLE cash_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    scope_type VARCHAR(10) NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    account_code VARCHAR(30) NOT NULL,
    account_name VARCHAR(120) NOT NULL,
    account_kind VARCHAR(20) NOT NULL DEFAULT 'cash',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_accounts_code (rw_id, account_code),
    KEY idx_cash_accounts_scope (rw_id, scope_type, rt_id, is_active),
    CONSTRAINT fk_cash_accounts_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_accounts_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_accounts_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_cash_accounts_scope CHECK ((scope_type = 'rw' AND rt_id IS NULL) OR (scope_type = 'rt' AND rt_id IS NOT NULL)),
    CONSTRAINT chk_cash_accounts_kind CHECK (account_kind IN ('cash','bank','other'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    cash_account_id BIGINT UNSIGNED NULL,
    category_type VARCHAR(12) NOT NULL,
    category_code VARCHAR(30) NULL,
    name VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_categories_code (rw_id, cash_account_id, category_code),
    KEY idx_cash_categories_type (rw_id, category_type, is_active),
    CONSTRAINT fk_cash_categories_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_categories_account FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT chk_cash_categories_type CHECK (category_type IN ('income','expense'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE due_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    billing_type VARCHAR(15) NOT NULL DEFAULT 'recurring',
    frequency VARCHAR(20) NOT NULL DEFAULT 'monthly',
    amount BIGINT UNSIGNED NOT NULL,
    due_day TINYINT UNSIGNED NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NULL,
    target_mode VARCHAR(20) NOT NULL DEFAULT 'all_active',
    max_advance_months TINYINT UNSIGNED NOT NULL DEFAULT 3,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_due_types_rw_code (rw_id, code),
    KEY idx_due_types_active (rw_id, is_active, billing_type),
    CONSTRAINT fk_due_types_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_due_types_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_due_types_billing CHECK (billing_type IN ('recurring','incidental')),
    CONSTRAINT chk_due_types_frequency CHECK (frequency IN ('monthly','once')),
    CONSTRAINT chk_due_types_target CHECK (target_mode IN ('all_active','selected_rts','selected_households')),
    CONSTRAINT chk_due_types_due_day CHECK (due_day IS NULL OR (due_day BETWEEN 1 AND 31)),
    CONSTRAINT chk_due_types_advance CHECK (max_advance_months <= 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE due_type_rt_targets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    due_type_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_due_type_rt_target (due_type_id, rt_id),
    CONSTRAINT fk_due_type_rt_due_type FOREIGN KEY (due_type_id) REFERENCES due_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_due_type_rt_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE due_type_household_targets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    due_type_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_due_type_household_target (due_type_id, household_id),
    CONSTRAINT fk_due_type_household_due_type FOREIGN KEY (due_type_id) REFERENCES due_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_due_type_household_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE due_type_cash_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    due_type_id BIGINT UNSIGNED NOT NULL,
    cash_account_id BIGINT UNSIGNED NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_due_type_cash_account (due_type_id, cash_account_id),
    KEY idx_due_type_cash_default (due_type_id, is_default),
    CONSTRAINT fk_due_type_cash_due_type FOREIGN KEY (due_type_id) REFERENCES due_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_due_type_cash_account FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_transfers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    transfer_number VARCHAR(60) NOT NULL,
    source_cash_account_id BIGINT UNSIGNED NOT NULL,
    destination_cash_account_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    transfer_date DATE NOT NULL,
    sent_at DATETIME NULL,
    received_at DATETIME NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    sent_by BIGINT UNSIGNED NULL,
    received_by BIGINT UNSIGNED NULL,
    source_entry_id BIGINT UNSIGNED NULL,
    destination_entry_id BIGINT UNSIGNED NULL,
    proof_file_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_transfers_number (rw_id, transfer_number),
    UNIQUE KEY uq_cash_transfers_source_entry (source_entry_id),
    UNIQUE KEY uq_cash_transfers_destination_entry (destination_entry_id),
    KEY idx_cash_transfers_status (rw_id, status, transfer_date),
    CONSTRAINT fk_cash_transfers_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_transfers_source FOREIGN KEY (source_cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_transfers_destination FOREIGN KEY (destination_cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_transfers_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_transfers_sender FOREIGN KEY (sent_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_cash_transfers_receiver FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_cash_transfers_proof FOREIGN KEY (proof_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT chk_cash_transfer_accounts CHECK (source_cash_account_id <> destination_cash_account_id),
    CONSTRAINT chk_cash_transfer_status CHECK (status IN ('draft','sent','received','rejected','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cash_account_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    transfer_id BIGINT UNSIGNED NULL,
    entry_number VARCHAR(60) NOT NULL,
    entry_date DATE NOT NULL,
    entry_type VARCHAR(20) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    description TEXT NULL,
    source_type VARCHAR(50) NULL,
    source_id BIGINT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    posted_at DATETIME NULL,
    reversal_of_id BIGINT UNSIGNED NULL,
    attachment_file_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_entries_number (cash_account_id, entry_number),
    UNIQUE KEY uq_cash_entries_source (source_type, source_id),
    KEY idx_cash_entries_account_date (cash_account_id, entry_date, status),
    KEY idx_cash_entries_transfer (transfer_id),
    KEY idx_cash_entries_category (category_id, entry_date),
    CONSTRAINT fk_cash_entries_account FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_entries_category FOREIGN KEY (category_id) REFERENCES cash_categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_entries_transfer FOREIGN KEY (transfer_id) REFERENCES cash_transfers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_entries_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_entries_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_cash_entries_reversal FOREIGN KEY (reversal_of_id) REFERENCES cash_entries(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_entries_attachment FOREIGN KEY (attachment_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT chk_cash_entries_type CHECK (entry_type IN ('income','expense','transfer_out','transfer_in','opening_balance','adjustment_in','adjustment_out')),
    CONSTRAINT chk_cash_entries_status CHECK (status IN ('draft','pending_approval','posted','reversed','void'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE cash_transfers
    ADD CONSTRAINT fk_cash_transfers_source_entry FOREIGN KEY (source_entry_id) REFERENCES cash_entries(id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_cash_transfers_destination_entry FOREIGN KEY (destination_entry_id) REFERENCES cash_entries(id) ON DELETE RESTRICT;

CREATE TABLE cash_transfer_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cash_transfer_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cash_transfer_logs_transfer (cash_transfer_id, created_at),
    CONSTRAINT fk_cash_transfer_logs_transfer FOREIGN KEY (cash_transfer_id) REFERENCES cash_transfers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_transfer_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dues (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    due_type_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    period_key VARCHAR(30) NOT NULL,
    period_start DATE NULL,
    period_end DATE NULL,
    issued_at DATE NOT NULL,
    due_date DATE NULL,
    amount BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
    notes TEXT NULL,
    generated_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dues_type_household_period (due_type_id, household_id, period_key),
    KEY idx_dues_rw_status_due (rw_id, status, due_date),
    KEY idx_dues_household_status (household_id, status),
    KEY idx_dues_rt_period (rw_id, period_start),
    CONSTRAINT fk_dues_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_dues_type FOREIGN KEY (due_type_id) REFERENCES due_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_dues_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT chk_dues_status CHECK (status IN ('unpaid','partial','paid','cancelled','credited'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    cash_account_id BIGINT UNSIGNED NOT NULL,
    payment_number VARCHAR(60) NOT NULL,
    payment_method VARCHAR(20) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    paid_at DATETIME NOT NULL,
    status VARCHAR(25) NOT NULL DEFAULT 'pending_verification',
    payer_user_id BIGINT UNSIGNED NULL,
    received_by BIGINT UNSIGNED NULL,
    verified_by BIGINT UNSIGNED NULL,
    verified_at DATETIME NULL,
    rejected_reason TEXT NULL,
    proof_file_id BIGINT UNSIGNED NULL,
    cash_entry_id BIGINT UNSIGNED NULL,
    idempotency_key VARCHAR(100) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_number (rw_id, payment_number),
    UNIQUE KEY uq_payments_cash_entry (cash_entry_id),
    UNIQUE KEY uq_payments_idempotency (idempotency_key),
    KEY idx_payments_household_status (household_id, status, paid_at),
    KEY idx_payments_account_status (cash_account_id, status, paid_at),
    CONSTRAINT fk_payments_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_cash_account FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_payer FOREIGN KEY (payer_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_receiver FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_proof FOREIGN KEY (proof_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT fk_payments_cash_entry FOREIGN KEY (cash_entry_id) REFERENCES cash_entries(id) ON DELETE RESTRICT,
    CONSTRAINT chk_payments_method CHECK (payment_method IN ('cash','bank_transfer','other')),
    CONSTRAINT chk_payments_status CHECK (status IN ('pending_verification','verified','rejected','reversed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_allocations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_id BIGINT UNSIGNED NOT NULL,
    due_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    allocation_order SMALLINT UNSIGNED NOT NULL,
    allocated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reversed_at DATETIME NULL,
    reversal_reason TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payment_allocation_order (payment_id, allocation_order),
    UNIQUE KEY uq_payment_due_allocation (payment_id, due_id),
    KEY idx_payment_allocations_due (due_id, reversed_at),
    CONSTRAINT fk_payment_allocations_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payment_allocations_due FOREIGN KEY (due_id) REFERENCES dues(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payment_allocations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    from_status VARCHAR(25) NULL,
    to_status VARCHAR(25) NOT NULL,
    action_note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_payment_logs_payment (payment_id, created_at),
    CONSTRAINT fk_payment_logs_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payment_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE household_credit_ledger (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    cash_account_id BIGINT UNSIGNED NULL,
    cash_entry_id BIGINT UNSIGNED NULL,
    entry_type VARCHAR(20) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    entry_date DATE NOT NULL,
    reference_type VARCHAR(40) NULL,
    reference_id BIGINT UNSIGNED NULL,
    description TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_credit_household_date (household_id, entry_date),
    KEY idx_credit_payment (payment_id),
    UNIQUE KEY uq_credit_cash_entry (cash_entry_id),
    CONSTRAINT fk_credit_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_cash_account FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_cash_entry FOREIGN KEY (cash_entry_id) REFERENCES cash_entries(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_credit_entry_type CHECK (entry_type IN ('credit','use','refund','adjustment_credit','adjustment_debit'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE credit_allocations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    credit_ledger_id BIGINT UNSIGNED NOT NULL,
    due_id BIGINT UNSIGNED NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_credit_allocation_ledger_due (credit_ledger_id, due_id),
    KEY idx_credit_allocations_due (due_id),
    CONSTRAINT fk_credit_allocations_ledger FOREIGN KEY (credit_ledger_id) REFERENCES household_credit_ledger(id) ON DELETE RESTRICT,
    CONSTRAINT fk_credit_allocations_due FOREIGN KEY (due_id) REFERENCES dues(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_period_closings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cash_account_id BIGINT UNSIGNED NOT NULL,
    period_year SMALLINT UNSIGNED NOT NULL,
    period_month TINYINT UNSIGNED NOT NULL,
    opening_balance BIGINT NOT NULL DEFAULT 0,
    total_income BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_expense BIGINT UNSIGNED NOT NULL DEFAULT 0,
    closing_balance BIGINT NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    closed_by BIGINT UNSIGNED NULL,
    closed_at DATETIME NULL,
    reopened_by BIGINT UNSIGNED NULL,
    reopened_at DATETIME NULL,
    reopen_reason TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_closing_account_period (cash_account_id, period_year, period_month),
    CONSTRAINT fk_cash_closing_account FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_closing_closed_by FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_cash_closing_reopened_by FOREIGN KEY (reopened_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_cash_closing_month CHECK (period_month BETWEEN 1 AND 12),
    CONSTRAINT chk_cash_closing_status CHECK (status IN ('open','closed','reopened'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cash_account_id BIGINT UNSIGNED NOT NULL,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    report_status VARCHAR(20) NOT NULL DEFAULT 'draft',
    opening_balance BIGINT NOT NULL DEFAULT 0,
    total_income BIGINT NOT NULL DEFAULT 0,
    total_expense BIGINT NOT NULL DEFAULT 0,
    closing_balance BIGINT NOT NULL DEFAULT 0,
    published_at DATETIME NULL,
    published_by BIGINT UNSIGNED NULL,
    pdf_file_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_reports_account_period (cash_account_id, period_start, period_end),
    KEY idx_cash_reports_status (report_status, published_at),
    CONSTRAINT fk_cash_reports_account FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_reports_publisher FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_cash_reports_pdf FOREIGN KEY (pdf_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT chk_cash_report_dates CHECK (period_end >= period_start),
    CONSTRAINT chk_cash_report_status CHECK (report_status IN ('draft','published','archived'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cash_report_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cash_report_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    entry_type VARCHAR(20) NOT NULL,
    line_label VARCHAR(160) NOT NULL,
    amount BIGINT NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_cash_report_lines_report (cash_report_id, sort_order),
    CONSTRAINT fk_cash_report_lines_report FOREIGN KEY (cash_report_id) REFERENCES cash_reports(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_report_lines_category FOREIGN KEY (category_id) REFERENCES cash_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. LETTERS: TYPE, REQUIRED ATTACHMENT SLOTS, REVISIONS, APPROVALS, NUMBERING
CREATE TABLE letter_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    template_body LONGTEXT NULL,
    number_format VARCHAR(255) NULL,
    approval_rt_required TINYINT(1) NOT NULL DEFAULT 1,
    approval_rw_required TINYINT(1) NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_letter_types_rw_code (rw_id, code),
    KEY idx_letter_types_active (rw_id, is_active),
    CONSTRAINT fk_letter_types_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_types_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_type_attachments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    letter_type_id BIGINT UNSIGNED NOT NULL,
    slot_key VARCHAR(50) NOT NULL,
    label VARCHAR(150) NOT NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 1,
    allowed_extensions VARCHAR(255) NOT NULL DEFAULT 'jpg,jpeg,png,pdf',
    max_size_bytes BIGINT UNSIGNED NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_letter_type_slot (letter_type_id, slot_key),
    KEY idx_letter_type_slots_order (letter_type_id, is_active, sort_order),
    CONSTRAINT fk_letter_type_attachments_type FOREIGN KEY (letter_type_id) REFERENCES letter_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    letter_type_id BIGINT UNSIGNED NOT NULL,
    version_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    template_name VARCHAR(150) NOT NULL,
    template_content LONGTEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_letter_template_version (letter_type_id, version_no),
    CONSTRAINT fk_letter_templates_type FOREIGN KEY (letter_type_id) REFERENCES letter_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_templates_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_number_sequences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    letter_type_id BIGINT UNSIGNED NOT NULL,
    sequence_year SMALLINT UNSIGNED NOT NULL,
    last_number BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_letter_sequence (rw_id, letter_type_id, sequence_year),
    CONSTRAINT fk_letter_sequences_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_sequences_type FOREIGN KEY (letter_type_id) REFERENCES letter_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    letter_type_id BIGINT UNSIGNED NOT NULL,
    applicant_user_id BIGINT UNSIGNED NULL,
    submitted_by_user_id BIGINT UNSIGNED NOT NULL,
    submission_mode VARCHAR(15) NOT NULL DEFAULT 'self',
    subject_name VARCHAR(160) NOT NULL,
    form_data_encrypted LONGTEXT NULL COMMENT 'Encrypted JSON payload; decrypt only in authorized application service',
    current_status VARCHAR(30) NOT NULL DEFAULT 'draft',
    current_revision_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    requested_at DATETIME NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_letter_requests_rt_status (rt_id, current_status, requested_at),
    KEY idx_letter_requests_household (household_id, created_at),
    KEY idx_letter_requests_rw_status (rw_id, current_status, requested_at),
    CONSTRAINT fk_letter_requests_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_requests_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_requests_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_requests_type FOREIGN KEY (letter_type_id) REFERENCES letter_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_requests_applicant FOREIGN KEY (applicant_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_letter_requests_submitter FOREIGN KEY (submitted_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_letter_submission_mode CHECK (submission_mode IN ('self','assisted')),
    CONSTRAINT chk_letter_request_status CHECK (current_status IN ('draft','submitted','rt_review','revision_required','rt_approved','rw_review','rw_rejected','ready_to_sign','signed','completed','closed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_revisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    letter_request_id BIGINT UNSIGNED NOT NULL,
    revision_no SMALLINT UNSIGNED NOT NULL,
    submitted_by BIGINT UNSIGNED NOT NULL,
    revision_status VARCHAR(25) NOT NULL DEFAULT 'submitted',
    revision_note TEXT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_letter_revision_number (letter_request_id, revision_no),
    CONSTRAINT fk_letter_revisions_request FOREIGN KEY (letter_request_id) REFERENCES letter_requests(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_revisions_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_letter_revision_status CHECK (revision_status IN ('draft','submitted','rejected_rt','rejected_rw','approved_rt','approved_rw','superseded'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_attachments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    letter_revision_id BIGINT UNSIGNED NOT NULL,
    letter_type_attachment_id BIGINT UNSIGNED NOT NULL,
    stored_file_id BIGINT UNSIGNED NOT NULL,
    source_attachment_id BIGINT UNSIGNED NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_letter_revision_slot (letter_revision_id, letter_type_attachment_id),
    KEY idx_letter_attachments_file (stored_file_id),
    CONSTRAINT fk_letter_attachments_revision FOREIGN KEY (letter_revision_id) REFERENCES letter_revisions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_attachments_slot FOREIGN KEY (letter_type_attachment_id) REFERENCES letter_type_attachments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_attachments_file FOREIGN KEY (stored_file_id) REFERENCES stored_files(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_attachments_source FOREIGN KEY (source_attachment_id) REFERENCES letter_attachments(id) ON DELETE SET NULL,
    CONSTRAINT fk_letter_attachments_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    letter_revision_id BIGINT UNSIGNED NOT NULL,
    approval_level VARCHAR(10) NOT NULL,
    decision VARCHAR(15) NOT NULL,
    reason TEXT NULL,
    slot_id BIGINT UNSIGNED NULL,
    decided_by BIGINT UNSIGNED NOT NULL,
    decided_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_letter_approvals_revision (letter_revision_id, approval_level, decided_at),
    CONSTRAINT fk_letter_approvals_revision FOREIGN KEY (letter_revision_id) REFERENCES letter_revisions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_approvals_slot FOREIGN KEY (slot_id) REFERENCES letter_type_attachments(id) ON DELETE SET NULL,
    CONSTRAINT fk_letter_approvals_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_letter_approval_level CHECK (approval_level IN ('rt','rw')),
    CONSTRAINT chk_letter_approval_decision CHECK (decision IN ('approved','rejected','revision'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_issued_documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    letter_request_id BIGINT UNSIGNED NOT NULL,
    rw_id BIGINT UNSIGNED NOT NULL,
    letter_type_id BIGINT UNSIGNED NOT NULL,
    letter_number VARCHAR(180) NOT NULL,
    sequence_year SMALLINT UNSIGNED NOT NULL,
    sequence_number BIGINT UNSIGNED NOT NULL,
    template_id BIGINT UNSIGNED NULL,
    pdf_file_id BIGINT UNSIGNED NULL,
    signed_rt_at DATETIME NULL,
    signed_rw_at DATETIME NULL,
    completed_at DATETIME NULL,
    recorded_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_issued_request (letter_request_id),
    UNIQUE KEY uq_issued_number (rw_id, letter_number),
    UNIQUE KEY uq_issued_sequence (rw_id, letter_type_id, sequence_year, sequence_number),
    CONSTRAINT fk_issued_request FOREIGN KEY (letter_request_id) REFERENCES letter_requests(id) ON DELETE RESTRICT,
    CONSTRAINT fk_issued_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_issued_letter_type FOREIGN KEY (letter_type_id) REFERENCES letter_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_issued_template FOREIGN KEY (template_id) REFERENCES letter_templates(id) ON DELETE SET NULL,
    CONSTRAINT fk_issued_pdf FOREIGN KEY (pdf_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT fk_issued_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE letter_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    letter_request_id BIGINT UNSIGNED NOT NULL,
    letter_revision_id BIGINT UNSIGNED NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    from_status VARCHAR(30) NULL,
    to_status VARCHAR(30) NOT NULL,
    note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_letter_logs_request (letter_request_id, created_at),
    CONSTRAINT fk_letter_logs_request FOREIGN KEY (letter_request_id) REFERENCES letter_requests(id) ON DELETE RESTRICT,
    CONSTRAINT fk_letter_logs_revision FOREIGN KEY (letter_revision_id) REFERENCES letter_revisions(id) ON DELETE SET NULL,
    CONSTRAINT fk_letter_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. ARTICLES, ACTIVITIES, MEETINGS, RONDA/TASKS
CREATE TABLE articles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    article_type VARCHAR(20) NOT NULL,
    title VARCHAR(220) NOT NULL,
    slug VARCHAR(240) NOT NULL,
    excerpt TEXT NULL,
    body_markdown LONGTEXT NOT NULL,
    featured_image_file_id BIGINT UNSIGNED NULL,
    visibility VARCHAR(20) NOT NULL DEFAULT 'public',
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    author_id BIGINT UNSIGNED NOT NULL,
    published_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_articles_rw_slug (rw_id, slug),
    KEY idx_articles_feed (rw_id, status, visibility, published_at),
    KEY idx_articles_rt (rt_id, status, published_at),
    CONSTRAINT fk_articles_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_articles_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_articles_image FOREIGN KEY (featured_image_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT fk_articles_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_articles_type CHECK (article_type IN ('announcement','news','umkm')),
    CONSTRAINT chk_articles_visibility CHECK (visibility IN ('public','residents','rt_specific')),
    CONSTRAINT chk_articles_status CHECK (status IN ('draft','published','archived')),
    CONSTRAINT chk_articles_rt_visibility CHECK ((visibility = 'rt_specific' AND rt_id IS NOT NULL) OR (visibility <> 'rt_specific'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_series (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    title VARCHAR(200) NOT NULL,
    activity_type VARCHAR(40) NOT NULL,
    recurrence_rule VARCHAR(255) NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_series_scope (rw_id, rt_id, is_active),
    CONSTRAINT fk_activity_series_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_series_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_series_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activities (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    series_id BIGINT UNSIGNED NULL,
    activity_type VARCHAR(40) NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NULL,
    location VARCHAR(255) NULL,
    visibility VARCHAR(20) NOT NULL DEFAULT 'residents',
    rsvp_enabled TINYINT(1) NOT NULL DEFAULT 0,
    capacity INT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    organizer_user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activities_scope_time (rw_id, rt_id, starts_at, status),
    KEY idx_activities_series (series_id),
    CONSTRAINT fk_activities_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activities_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activities_series FOREIGN KEY (series_id) REFERENCES activity_series(id) ON DELETE SET NULL,
    CONSTRAINT fk_activities_organizer FOREIGN KEY (organizer_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_activities_visibility CHECK (visibility IN ('public','residents','rt_specific')),
    CONSTRAINT chk_activities_status CHECK (status IN ('draft','published','cancelled','completed')),
    CONSTRAINT chk_activities_dates CHECK (ends_at IS NULL OR ends_at >= starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_zones (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_id BIGINT UNSIGNED NOT NULL,
    zone_name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    responsible_user_id BIGINT UNSIGNED NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_zones_activity (activity_id, sort_order),
    CONSTRAINT fk_activity_zones_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_zones_responsible FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_registrations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NULL,
    resident_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    registration_status VARCHAR(20) NOT NULL DEFAULT 'registered',
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_activity_registration_household (activity_id, household_id),
    UNIQUE KEY uq_activity_registration_resident (activity_id, resident_id),
    CONSTRAINT fk_activity_reg_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_reg_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_reg_resident FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_reg_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_activity_reg_status CHECK (registration_status IN ('registered','cancelled','waitlisted')),
    CONSTRAINT chk_activity_reg_subject CHECK ((household_id IS NOT NULL AND resident_id IS NULL) OR (household_id IS NULL AND resident_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_attendances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NULL,
    resident_id BIGINT UNSIGNED NULL,
    attendance_status VARCHAR(20) NOT NULL DEFAULT 'present',
    recorded_by BIGINT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes TEXT NULL,
    PRIMARY KEY (id),
    KEY idx_activity_attendance_activity (activity_id, attendance_status),
    KEY idx_activity_attendance_household (household_id),
    KEY idx_activity_attendance_resident (resident_id),
    CONSTRAINT fk_activity_att_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_att_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_att_resident FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_att_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_activity_att_status CHECK (attendance_status IN ('present','absent','excused')),
    CONSTRAINT chk_activity_att_subject CHECK ((household_id IS NOT NULL AND resident_id IS NULL) OR (household_id IS NULL AND resident_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_photos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    caption VARCHAR(255) NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_photos_activity (activity_id),
    CONSTRAINT fk_activity_photos_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_photos_file FOREIGN KEY (file_id) REFERENCES stored_files(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_photos_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_followups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_id BIGINT UNSIGNED NOT NULL,
    decision_text TEXT NOT NULL,
    responsible_user_id BIGINT UNSIGNED NULL,
    due_date DATE NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'not_started',
    completed_at DATETIME NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_followups_activity (activity_id, status),
    CONSTRAINT fk_activity_followups_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_activity_followups_responsible FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_activity_followups_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_activity_followup_status CHECK (status IN ('not_started','in_progress','completed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE minutes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    minutes_content LONGTEXT NOT NULL,
    visibility VARCHAR(20) NOT NULL DEFAULT 'residents',
    recorded_by BIGINT UNSIGNED NOT NULL,
    published_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_minutes_activity (activity_id),
    CONSTRAINT fk_minutes_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_minutes_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_minutes_visibility CHECK (visibility IN ('public','residents','rt_specific'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(30) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_task_types_rw_code (rw_id, code),
    CONSTRAINT fk_task_types_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NOT NULL,
    task_type_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    assignment_mode VARCHAR(15) NOT NULL DEFAULT 'household',
    notes TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tasks_rt_period (rt_id, period_start, period_end, status),
    CONSTRAINT fk_tasks_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tasks_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tasks_type FOREIGN KEY (task_type_id) REFERENCES task_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_tasks_mode CHECK (assignment_mode IN ('household','resident')),
    CONSTRAINT chk_tasks_dates CHECK (period_end >= period_start),
    CONSTRAINT chk_tasks_status CHECK (status IN ('draft','published','completed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NULL,
    resident_id BIGINT UNSIGNED NULL,
    scheduled_date DATE NOT NULL,
    time_start TIME NULL,
    time_end TIME NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'assigned',
    attendance_status VARCHAR(20) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_task_assignments_task_date (task_id, scheduled_date),
    KEY idx_task_assignments_household (household_id, scheduled_date),
    KEY idx_task_assignments_resident (resident_id, scheduled_date),
    CONSTRAINT fk_task_assignments_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_assignments_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_assignments_resident FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE RESTRICT,
    CONSTRAINT chk_task_assignment_subject CHECK ((household_id IS NOT NULL AND resident_id IS NULL) OR (household_id IS NULL AND resident_id IS NOT NULL)),
    CONSTRAINT chk_task_assignment_status CHECK (status IN ('assigned','swapped','completed','cancelled')),
    CONSTRAINT chk_task_attendance_status CHECK (attendance_status IS NULL OR attendance_status IN ('present','absent','excused'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_swaps (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_assignment_id BIGINT UNSIGNED NOT NULL,
    requested_by_user_id BIGINT UNSIGNED NOT NULL,
    replacement_household_id BIGINT UNSIGNED NULL,
    replacement_resident_id BIGINT UNSIGNED NULL,
    reason TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    review_note TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_task_swaps_status (status, created_at),
    CONSTRAINT fk_task_swaps_assignment FOREIGN KEY (task_assignment_id) REFERENCES task_assignments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_swaps_requester FOREIGN KEY (requested_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_swaps_household FOREIGN KEY (replacement_household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_swaps_resident FOREIGN KEY (replacement_resident_id) REFERENCES residents(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_swaps_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_task_swap_status CHECK (status IN ('pending','approved','rejected','withdrawn')),
    CONSTRAINT chk_task_swap_replacement CHECK ((replacement_household_id IS NOT NULL AND replacement_resident_id IS NULL) OR (replacement_household_id IS NULL AND replacement_resident_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_id BIGINT UNSIGNED NOT NULL,
    task_assignment_id BIGINT UNSIGNED NULL,
    reported_by BIGINT UNSIGNED NOT NULL,
    event_at DATETIME NOT NULL,
    event_description TEXT NOT NULL,
    location_text VARCHAR(255) NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_task_logs_task_time (task_id, event_at),
    CONSTRAINT fk_task_logs_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE RESTRICT,
    CONSTRAINT fk_task_logs_assignment FOREIGN KEY (task_assignment_id) REFERENCES task_assignments(id) ON DELETE SET NULL,
    CONSTRAINT fk_task_logs_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. COMPLAINTS AND SOS
CREATE TABLE complaints (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    reported_by BIGINT UNSIGNED NOT NULL,
    complaint_number VARCHAR(60) NOT NULL,
    category VARCHAR(50) NOT NULL,
    priority VARCHAR(15) NOT NULL DEFAULT 'normal',
    description TEXT NOT NULL,
    location_text VARCHAR(255) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'received',
    assigned_to BIGINT UNSIGNED NULL,
    forwarded_to_rw_at DATETIME NULL,
    closed_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_complaints_number (rw_id, complaint_number),
    KEY idx_complaints_rt_status (rt_id, status, created_at),
    KEY idx_complaints_household (household_id, created_at),
    CONSTRAINT fk_complaints_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_complaints_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_complaints_priority CHECK (priority IN ('low','normal','high','urgent')),
    CONSTRAINT chk_complaints_status CHECK (status IN ('received','in_progress','forwarded','waiting_info','resolved','rejected','closed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE complaint_attachments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    complaint_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_complaint_attachments_complaint (complaint_id),
    CONSTRAINT fk_complaint_attachments_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE RESTRICT,
    CONSTRAINT fk_complaint_attachments_file FOREIGN KEY (file_id) REFERENCES stored_files(id) ON DELETE RESTRICT,
    CONSTRAINT fk_complaint_attachments_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE complaint_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    complaint_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    response_text TEXT NULL,
    is_visible_to_reporter TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_complaint_logs_complaint (complaint_id, created_at),
    CONSTRAINT fk_complaint_logs_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE RESTRICT,
    CONSTRAINT fk_complaint_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sos_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    reported_by BIGINT UNSIGNED NOT NULL,
    sos_number VARCHAR(60) NOT NULL,
    incident_type VARCHAR(20) NOT NULL,
    short_note VARCHAR(500) NULL,
    address_snapshot TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'received',
    acknowledged_by BIGINT UNSIGNED NULL,
    acknowledged_at DATETIME NULL,
    handled_by BIGINT UNSIGNED NULL,
    handled_at DATETIME NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sos_number (rw_id, sos_number),
    KEY idx_sos_rt_status (rt_id, status, created_at),
    KEY idx_sos_reporter (reported_by, created_at),
    CONSTRAINT fk_sos_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sos_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sos_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sos_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sos_acknowledged_by FOREIGN KEY (acknowledged_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sos_handled_by FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_sos_type CHECK (incident_type IN ('medical','security','fire','other')),
    CONSTRAINT chk_sos_status CHECK (status IN ('received','acknowledged','handling','completed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sos_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sos_request_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_sos_logs_request (sos_request_id, created_at),
    CONSTRAINT fk_sos_logs_request FOREIGN KEY (sos_request_id) REFERENCES sos_requests(id) ON DELETE RESTRICT,
    CONSTRAINT fk_sos_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. DATA CONSISTENCY CHECK (DCC)
CREATE TABLE data_consistency_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rule_code VARCHAR(40) NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    severity VARCHAR(15) NOT NULL DEFAULT 'warning',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    rule_config JSON NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dcc_rule_code (rule_code),
    CONSTRAINT chk_dcc_severity CHECK (severity IN ('info','warning','high','critical'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE data_consistency_findings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rule_id BIGINT UNSIGNED NOT NULL,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    finding_key VARCHAR(191) NOT NULL,
    description TEXT NOT NULL,
    finding_status VARCHAR(20) NOT NULL DEFAULT 'open',
    detected_at DATETIME NOT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    review_reason TEXT NULL,
    resolved_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dcc_finding_key (finding_key),
    KEY idx_dcc_scope_status (rw_id, rt_id, finding_status, detected_at),
    KEY idx_dcc_entity (entity_type, entity_id),
    CONSTRAINT fk_dcc_findings_rule FOREIGN KEY (rule_id) REFERENCES data_consistency_rules(id) ON DELETE RESTRICT,
    CONSTRAINT fk_dcc_findings_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_dcc_findings_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_dcc_findings_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_dcc_finding_status CHECK (finding_status IN ('open','reviewed','resolved','ignored'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. SOCIAL ASSISTANCE (BNS) — RESTRICTED DATA
CREATE TABLE social_aid_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(160) NOT NULL,
    aid_form VARCHAR(20) NOT NULL,
    period_label VARCHAR(80) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_aid_type_code (rw_id, code),
    CONSTRAINT fk_social_aid_types_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_types_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_social_aid_form CHECK (aid_form IN ('money','goods','service'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE social_aid_eligibility (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    social_aid_type_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    monthly_income_amount BIGINT UNSIGNED NULL,
    dependents_count SMALLINT UNSIGNED NULL,
    housing_condition VARCHAR(80) NULL,
    has_disability TINYINT(1) NULL,
    has_elderly TINYINT(1) NULL,
    has_orphan TINYINT(1) NULL,
    other_criteria JSON NULL,
    notes TEXT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_aid_eligibility (social_aid_type_id, household_id),
    CONSTRAINT fk_social_aid_eligibility_type FOREIGN KEY (social_aid_type_id) REFERENCES social_aid_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_eligibility_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_eligibility_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE social_aid_marks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    social_aid_type_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    marked_by BIGINT UNSIGNED NOT NULL,
    marked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_aid_mark (social_aid_type_id, household_id),
    CONSTRAINT fk_social_aid_marks_type FOREIGN KEY (social_aid_type_id) REFERENCES social_aid_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_marks_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_marks_user FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE social_aid_applications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    social_aid_type_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    originating_rt_id BIGINT UNSIGNED NOT NULL,
    application_status VARCHAR(30) NOT NULL DEFAULT 'candidate',
    submitted_by BIGINT UNSIGNED NULL,
    submitted_at DATETIME NULL,
    forwarded_by BIGINT UNSIGNED NULL,
    forwarded_at DATETIME NULL,
    status_reason TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_aid_application (social_aid_type_id, household_id),
    KEY idx_social_aid_application_rt_status (originating_rt_id, application_status),
    KEY idx_social_aid_application_status (application_status, created_at),
    CONSTRAINT fk_social_aid_app_type FOREIGN KEY (social_aid_type_id) REFERENCES social_aid_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_app_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_app_rt FOREIGN KEY (originating_rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_app_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_social_aid_app_forwarder FOREIGN KEY (forwarded_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_social_aid_app_status CHECK (application_status IN ('candidate','proposed','forwarded','rejected_rw','needs_revision','selected_by_village','not_selected','realized','closed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE social_aid_decisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    social_aid_type_id BIGINT UNSIGNED NOT NULL,
    decision_number VARCHAR(120) NOT NULL,
    decision_date DATE NOT NULL,
    issuing_authority VARCHAR(180) NOT NULL,
    decision_file_id BIGINT UNSIGNED NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_aid_decision_number (social_aid_type_id, decision_number),
    CONSTRAINT fk_social_aid_decision_type FOREIGN KEY (social_aid_type_id) REFERENCES social_aid_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_decision_file FOREIGN KEY (decision_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT fk_social_aid_decision_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE social_aid_decision_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    decision_id BIGINT UNSIGNED NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    result_status VARCHAR(20) NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_aid_decision_application (decision_id, application_id),
    UNIQUE KEY uq_social_aid_application_decision (application_id),
    CONSTRAINT fk_social_aid_decision_items_decision FOREIGN KEY (decision_id) REFERENCES social_aid_decisions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_decision_items_application FOREIGN KEY (application_id) REFERENCES social_aid_applications(id) ON DELETE RESTRICT,
    CONSTRAINT chk_social_aid_decision_result CHECK (result_status IN ('selected','not_selected'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE social_aid_distributions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    distribution_date DATE NOT NULL,
    distribution_form VARCHAR(20) NOT NULL,
    amount BIGINT UNSIGNED NULL,
    description TEXT NULL,
    proof_file_id BIGINT UNSIGNED NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_social_aid_distribution_app (application_id, distribution_date),
    CONSTRAINT fk_social_aid_distribution_application FOREIGN KEY (application_id) REFERENCES social_aid_applications(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_distribution_file FOREIGN KEY (proof_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT fk_social_aid_distribution_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_social_aid_distribution_form CHECK (distribution_form IN ('money','goods','service'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE social_aid_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    from_status VARCHAR(30) NULL,
    to_status VARCHAR(30) NOT NULL,
    reason TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_social_aid_logs_app (application_id, created_at),
    CONSTRAINT fk_social_aid_logs_app FOREIGN KEY (application_id) REFERENCES social_aid_applications(id) ON DELETE RESTRICT,
    CONSTRAINT fk_social_aid_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. P2 TABLES: NEWCOMERS/VISITORS AND INVENTORY
CREATE TABLE newcomers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rt_id BIGINT UNSIGNED NOT NULL,
    full_name VARCHAR(160) NOT NULL,
    identity_ciphertext TEXT NULL,
    identity_hmac BINARY(32) NULL,
    origin_address TEXT NULL,
    stay_start DATE NULL,
    stay_end DATE NULL,
    contact_ciphertext TEXT NULL,
    host_name VARCHAR(160) NULL,
    consent_file_id BIGINT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    recorded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_newcomers_rt_status (rt_id, status),
    CONSTRAINT fk_newcomers_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_newcomers_consent FOREIGN KEY (consent_file_id) REFERENCES stored_files(id) ON DELETE SET NULL,
    CONSTRAINT fk_newcomers_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_newcomers_status CHECK (status IN ('active','completed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE visitors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rt_id BIGINT UNSIGNED NOT NULL,
    house_id BIGINT UNSIGNED NULL,
    visitor_name VARCHAR(160) NOT NULL,
    origin_text VARCHAR(255) NULL,
    purpose VARCHAR(255) NULL,
    check_in_at DATETIME NOT NULL,
    check_out_at DATETIME NULL,
    host_name VARCHAR(160) NULL,
    contact_ciphertext TEXT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_visitors_rt_checkin (rt_id, check_in_at),
    CONSTRAINT fk_visitors_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_visitors_house FOREIGN KEY (house_id) REFERENCES houses(id) ON DELETE SET NULL,
    CONSTRAINT fk_visitors_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    asset_code VARCHAR(50) NOT NULL,
    asset_name VARCHAR(160) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    condition_status VARCHAR(30) NOT NULL DEFAULT 'good',
    storage_location VARCHAR(255) NULL,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assets_rw_code (rw_id, asset_code),
    KEY idx_assets_scope (rw_id, rt_id, is_active),
    CONSTRAINT fk_assets_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_assets_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_assets_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_assets_condition CHECK (condition_status IN ('good','minor_damage','damaged','unavailable'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE asset_loans (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    asset_id BIGINT UNSIGNED NOT NULL,
    household_id BIGINT UNSIGNED NOT NULL,
    requested_by BIGINT UNSIGNED NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    approved_at DATETIME NULL,
    due_back_at DATETIME NOT NULL,
    returned_at DATETIME NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'requested',
    condition_out VARCHAR(30) NULL,
    condition_return VARCHAR(30) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_asset_loans_asset_status (asset_id, status),
    KEY idx_asset_loans_household (household_id, requested_at),
    CONSTRAINT fk_asset_loans_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE RESTRICT,
    CONSTRAINT fk_asset_loans_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE RESTRICT,
    CONSTRAINT fk_asset_loans_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_asset_loans_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_asset_loan_status CHECK (status IN ('requested','approved','rejected','borrowed','returned','overdue','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. DATA IMPORT TRACKING
CREATE TABLE data_import_batches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rw_id BIGINT UNSIGNED NOT NULL,
    rt_id BIGINT UNSIGNED NULL,
    import_type VARCHAR(40) NOT NULL,
    source_filename VARCHAR(255) NOT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    valid_rows INT UNSIGNED NOT NULL DEFAULT 0,
    invalid_rows INT UNSIGNED NOT NULL DEFAULT 0,
    imported_rows INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'uploaded',
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_import_batches_scope (rw_id, rt_id, status, created_at),
    CONSTRAINT fk_import_batches_rw FOREIGN KEY (rw_id) REFERENCES rws(id) ON DELETE RESTRICT,
    CONSTRAINT fk_import_batches_rt FOREIGN KEY (rt_id) REFERENCES rts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_import_batches_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_import_batch_status CHECK (status IN ('uploaded','validating','ready','imported','failed','cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE data_import_rows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_id BIGINT UNSIGNED NOT NULL,
    row_number INT UNSIGNED NOT NULL,
    row_payload JSON NOT NULL,
    validation_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    validation_errors JSON NULL,
    imported_entity_type VARCHAR(50) NULL,
    imported_entity_id BIGINT UNSIGNED NULL,
    imported_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_import_batch_row (batch_id, row_number),
    KEY idx_import_rows_status (batch_id, validation_status),
    CONSTRAINT fk_import_rows_batch FOREIGN KEY (batch_id) REFERENCES data_import_batches(id) ON DELETE RESTRICT,
    CONSTRAINT chk_import_row_status CHECK (validation_status IN ('pending','valid','invalid','imported','skipped'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. RECOMMENDED SEED DATA FOR DCC RULES
INSERT INTO data_consistency_rules (rule_code, title, description, severity, is_active) VALUES
('DCC_NIK_DUPLICATE','NIK duplikat','NIK yang sama ditemukan pada lebih dari satu warga di dalam satu RW.','high',1),
('DCC_KK_DUPLICATE','Nomor KK duplikat','Nomor KK yang sama ditemukan lebih dari satu kali.','high',1),
('DCC_KK_NO_HEAD','KK tanpa kepala keluarga','Rumah tangga tidak mempunyai kepala keluarga yang ditandai.','warning',1),
('DCC_RESIDENT_NO_KK','Anggota tanpa KK','Warga tidak terhubung dengan rumah tangga.','high',1),
('DCC_KK_NO_HOUSE','KK tanpa rumah','Rumah tangga belum terhubung dengan rumah.','warning',1),
('DCC_HOUSE_NO_KK','Rumah tanpa KK','Rumah aktif tidak memiliki rumah tangga terhubung.','info',1),
('DCC_MOVED_UNPAID','Warga pindah/meninggal bertagihan','Status kependudukan dan tagihan perlu ditinjau.','warning',1),
('DCC_INACTIVE_DUE','KK tidak aktif masih ditagih','KK tidak aktif masih memiliki tagihan aktif.','high',1),
('DCC_INVALID_BIRTH','Tanggal lahir tidak wajar','Tanggal lahir di masa depan atau di luar rentang valid.','warning',1),
('DCC_INVALID_RELATIONSHIP','Hubungan keluarga tidak valid','Nilai hubungan keluarga tidak termasuk daftar yang diizinkan.','warning',1),
('DCC_PHONE_FORMAT','Format nomor HP perlu diperiksa','Nomor HP tidak sesuai format dasar.','info',1),
('DCC_DUPLICATE_KK_ACCOUNT','Akun KK ganda','Lebih dari satu akun aktif terhubung ke KK yang sama.','high',1);

-- END OF SCHEMA
-- Important application/service-layer rules are documented in the companion
-- Database Design document. Several business invariants require transactions,
-- row locks, Laravel Policies, and scheduled jobs; SQL constraints alone are
-- not sufficient.
