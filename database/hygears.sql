-- Canonical, self-contained website database. Safe to import repeatedly: it does
-- not drop the database or existing rows. Back up before applying schema changes.
CREATE DATABASE IF NOT EXISTS hygears_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hygears_db;


--  PEOPLE AND ROLES
-- Anyone who signs the attendance log (members and visitors).
-- A visitor = person with no row in `member`.
CREATE TABLE IF NOT EXISTS person (
  person_id      INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  student_id     VARCHAR(20)   NULL,          -- empty for visitors that are not pupian
  first_name     VARCHAR(50)   NOT NULL,
  last_name      VARCHAR(50)   NOT NULL,
  contact_number VARCHAR(20)   NULL,
  affiliation    VARCHAR(100)  NULL,          -- outsider's affiliation i.e, their school or whatever
  PRIMARY KEY (person_id),
  UNIQUE KEY uq_person_student_id (student_id),  
  KEY idx_person_name (last_name, first_name)
);

CREATE TABLE IF NOT EXISTS role (
  role_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(30)  NOT NULL,
  can_approve BOOLEAN      NOT NULL DEFAULT FALSE,
  PRIMARY KEY (role_id),
  UNIQUE KEY uq_role_name (name)
);

-- club members specialization.
CREATE TABLE IF NOT EXISTS member (
  person_id INT UNSIGNED NOT NULL,            -- same value as person.person_id
  role_id   INT UNSIGNED NOT NULL,
  email     VARCHAR(100) NULL,
  is_active BOOLEAN      NOT NULL DEFAULT TRUE,
  joined_on DATE         NOT NULL,
  PRIMARY KEY (person_id),
  KEY idx_member_role (role_id),
  CONSTRAINT fk_member_person FOREIGN KEY (person_id) REFERENCES person (person_id),
  CONSTRAINT fk_member_role   FOREIGN KEY (role_id)   REFERENCES role (role_id)
);

--  ATTENDANCE
CREATE TABLE IF NOT EXISTS purpose (
  purpose_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(50)  NOT NULL,
  PRIMARY KEY (purpose_id),
  UNIQUE KEY uq_purpose_name (name)
);

CREATE TABLE IF NOT EXISTS attendance (
  attendance_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  person_id     INT UNSIGNED NOT NULL,
  purpose_id    INT UNSIGNED NOT NULL,
  time_in       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  time_out      DATETIME     NULL,            -- NULL while the person hasn't signed out or left
  notes         VARCHAR(255) NULL,
  PRIMARY KEY (attendance_id),
  KEY idx_attendance_person  (person_id),
  KEY idx_attendance_purpose (purpose_id),
  KEY idx_attendance_time_in (time_in),
  CONSTRAINT fk_attendance_person  FOREIGN KEY (person_id)  REFERENCES person (person_id),
  CONSTRAINT fk_attendance_purpose FOREIGN KEY (purpose_id) REFERENCES purpose (purpose_id),
  CONSTRAINT chk_attendance_times  CHECK (time_out IS NULL OR time_out > time_in)
);

--  INVENTORY
CREATE TABLE IF NOT EXISTS category (
  category_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(50)  NOT NULL,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_category_name (name)
);

CREATE TABLE IF NOT EXISTS item (
  item_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id    INT UNSIGNED NOT NULL,
  name           VARCHAR(100) NOT NULL,
  item_type      ENUM('tool', 'consumable') NOT NULL,
  quantity_total INT UNSIGNED NOT NULL DEFAULT 0,  -- tools: units owned; consumables: stock
  reorder_level  INT UNSIGNED NULL,
  description    VARCHAR(500) NULL,
  image_path     VARCHAR(255) NULL,
  is_active      BOOLEAN      NOT NULL DEFAULT TRUE,
  PRIMARY KEY (item_id),
  UNIQUE KEY uq_item_name (name),
  KEY idx_item_category (category_id),
  CONSTRAINT fk_item_category FOREIGN KEY (category_id) REFERENCES category (category_id)
);

CREATE TABLE IF NOT EXISTS restock (
  restock_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  item_id      INT UNSIGNED NOT NULL,
  quantity     INT UNSIGNED NOT NULL,
  restocked_on DATE         NOT NULL,
  notes        VARCHAR(255) NULL,
  PRIMARY KEY (restock_id),
  KEY idx_restock_item (item_id),
  CONSTRAINT fk_restock_item FOREIGN KEY (item_id) REFERENCES item (item_id),
  CONSTRAINT chk_restock_qty CHECK (quantity > 0)
);

-- Audited manual inventory corrections; positive and negative deltas are allowed.
CREATE TABLE IF NOT EXISTS stock_adjustment (
  adjustment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  item_id INT UNSIGNED NOT NULL,
  quantity_delta INT NOT NULL,
  reason VARCHAR(255) NOT NULL,
  adjusted_by INT UNSIGNED NOT NULL,
  adjusted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (adjustment_id),
  KEY idx_adjustment_item_date (item_id, adjusted_at),
  KEY idx_adjustment_member (adjusted_by),
  CONSTRAINT fk_adjustment_item FOREIGN KEY (item_id) REFERENCES item (item_id),
  CONSTRAINT fk_adjustment_member FOREIGN KEY (adjusted_by) REFERENCES member (person_id),
  CONSTRAINT chk_adjustment_nonzero CHECK (quantity_delta <> 0)
);

--  REQUESTS (borrowing tools / taking consumables)
CREATE TABLE IF NOT EXISTS item_request (
  request_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_code VARCHAR(48) NOT NULL,
  requested_by INT UNSIGNED NOT NULL,         -- must be a member
  purpose_id   INT UNSIGNED NULL,
  purpose_details VARCHAR(300) NULL,
  pickup_date  DATE         NULL,
  decided_by   INT UNSIGNED NULL,             -- approver, NULL while pending
  requested_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at   DATETIME     NULL,
  status       ENUM('pending', 'approved', 'picked_up', 'rejected', 'completed') NOT NULL DEFAULT 'pending',
  remarks      VARCHAR(255) NULL,
  PRIMARY KEY (request_id),
  UNIQUE KEY uq_request_code (request_code),
  KEY idx_request_requested_by (requested_by),
  KEY idx_request_decided_by   (decided_by),
  KEY idx_request_purpose (purpose_id),
  KEY idx_request_status       (status),
  CONSTRAINT fk_request_requested_by FOREIGN KEY (requested_by) REFERENCES member (person_id),
  CONSTRAINT fk_request_decided_by   FOREIGN KEY (decided_by)   REFERENCES member (person_id),
  CONSTRAINT fk_request_purpose      FOREIGN KEY (purpose_id)   REFERENCES purpose (purpose_id),
  -- so nobody approves their own request
  CONSTRAINT chk_request_not_self CHECK (decided_by IS NULL OR decided_by <> requested_by),
  -- pending = no decision yet, anything else = decider and time are recorded
  CONSTRAINT chk_request_decision CHECK (
       (status = 'pending' AND decided_by IS NULL     AND decided_at IS NULL)
    OR (status <> 'pending' AND decided_by IS NOT NULL AND decided_at IS NOT NULL)
  ),
  CONSTRAINT chk_request_decided_after CHECK (decided_at IS NULL OR decided_at >= requested_at)
);

CREATE TABLE IF NOT EXISTS request_line (
  line_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id  INT UNSIGNED NOT NULL,
  item_id     INT UNSIGNED NOT NULL,
  quantity    INT UNSIGNED NOT NULL,
  due_date    DATE         NULL,              -- tools only
  returned_at DATETIME     NULL,              -- tools only, NULL until returned
  PRIMARY KEY (line_id),
  UNIQUE KEY uq_line_request_item (request_id, item_id),   -- one line per item per request
  KEY idx_line_item (item_id),
  CONSTRAINT fk_line_request FOREIGN KEY (request_id) REFERENCES item_request (request_id),
  CONSTRAINT fk_line_item    FOREIGN KEY (item_id)    REFERENCES item (item_id),
  CONSTRAINT chk_line_qty    CHECK (quantity > 0)
);

-- Upgrade databases created by the previous two-file schema without dropping
-- their records. These checks make the migration safe to repeat.
DELIMITER $$
DROP PROCEDURE IF EXISTS migrate_hygears_web_schema$$
CREATE PROCEDURE migrate_hygears_web_schema()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'item_request'
                   AND column_name = 'request_code') THEN
    ALTER TABLE item_request ADD COLUMN request_code VARCHAR(48) NULL;
    UPDATE item_request
       SET request_code = CONCAT('HYG-', DATE_FORMAT(requested_at, '%Y'), '-', UPPER(HEX(RANDOM_BYTES(16))))
     WHERE request_code IS NULL;
    ALTER TABLE item_request MODIFY request_code VARCHAR(48) NOT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'item_request'
                   AND column_name = 'status' AND column_type LIKE '%picked_up%') THEN
    ALTER TABLE item_request MODIFY status ENUM('pending', 'approved', 'picked_up', 'rejected', 'completed')
      NOT NULL DEFAULT 'pending';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'item_request'
                   AND index_name = 'uq_request_code') THEN
    ALTER TABLE item_request ADD UNIQUE KEY uq_request_code (request_code);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'item_request'
                   AND column_name = 'purpose_id') THEN
    ALTER TABLE item_request ADD COLUMN purpose_id INT UNSIGNED NULL,
                              ADD KEY idx_request_purpose (purpose_id);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'item_request'
                   AND column_name = 'purpose_details') THEN
    ALTER TABLE item_request ADD COLUMN purpose_details VARCHAR(300) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'item_request'
                   AND column_name = 'pickup_date') THEN
    ALTER TABLE item_request ADD COLUMN pickup_date DATE NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'item'
                   AND column_name = 'description') THEN
    ALTER TABLE item ADD COLUMN description VARCHAR(500) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'item'
                   AND column_name = 'image_path') THEN
    ALTER TABLE item ADD COLUMN image_path VARCHAR(255) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints
                 WHERE constraint_schema = DATABASE() AND table_name = 'item_request'
                   AND constraint_name = 'fk_request_purpose') THEN
    ALTER TABLE item_request ADD CONSTRAINT fk_request_purpose
      FOREIGN KEY (purpose_id) REFERENCES purpose (purpose_id);
  END IF;
END$$
CALL migrate_hygears_web_schema()$$
DROP PROCEDURE migrate_hygears_web_schema$$
DELIMITER ;

--  TRIGGERS, for additional checks 

DELIMITER $$

DROP TRIGGER IF EXISTS trg_member_requires_student_id_ins$$
DROP TRIGGER IF EXISTS trg_person_keep_student_id_upd$$
DROP TRIGGER IF EXISTS trg_request_approver_ins$$
DROP TRIGGER IF EXISTS trg_request_approver_upd$$
DROP TRIGGER IF EXISTS trg_request_active_member_ins$$
DROP TRIGGER IF EXISTS trg_request_active_member_upd$$
DROP TRIGGER IF EXISTS trg_line_consumable_ins$$
DROP TRIGGER IF EXISTS trg_line_consumable_upd$$

-- A member must have a student ID.
CREATE TRIGGER trg_member_requires_student_id_ins
BEFORE INSERT ON member
FOR EACH ROW
BEGIN
  IF (SELECT student_id FROM person WHERE person_id = NEW.person_id) IS NULL THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'A club member must have a student ID.';
  END IF;
END$$

-- Person who is already a member cannot lose their student ID.
CREATE TRIGGER trg_person_keep_student_id_upd
BEFORE UPDATE ON person
FOR EACH ROW
BEGIN
  IF NEW.student_id IS NULL
     AND EXISTS (SELECT 1 FROM member WHERE person_id = NEW.person_id) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Cannot remove the student ID of a club member.';
  END IF;
END$$

-- Only a member whose role has can_approve = TRUE may decide a request.
CREATE TRIGGER trg_request_approver_ins
BEFORE INSERT ON item_request
FOR EACH ROW
BEGIN
  IF NEW.decided_by IS NOT NULL
     AND NOT EXISTS (SELECT 1
                     FROM member m JOIN role r ON r.role_id = m.role_id
                     WHERE m.person_id = NEW.decided_by
                       AND m.is_active = TRUE
                       AND r.can_approve = TRUE) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'decided_by must be an active member whose role can approve requests.';
  END IF;
END$$

CREATE TRIGGER trg_request_approver_upd
BEFORE UPDATE ON item_request
FOR EACH ROW
BEGIN
  IF NEW.decided_by IS NOT NULL AND NOT (NEW.decided_by <=> OLD.decided_by)
     AND NOT EXISTS (SELECT 1
                     FROM member m JOIN role r ON r.role_id = m.role_id
                     WHERE m.person_id = NEW.decided_by
                       AND m.is_active = TRUE
                       AND r.can_approve = TRUE) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'decided_by must be an active member whose role can approve requests.';
  END IF;
END$$

-- Reservations are limited to members who are currently active.
CREATE TRIGGER trg_request_active_member_ins
BEFORE INSERT ON item_request
FOR EACH ROW
BEGIN
  IF NOT EXISTS (SELECT 1 FROM member WHERE person_id = NEW.requested_by AND is_active = TRUE) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Only an active member may create a request.';
  END IF;
END$$

CREATE TRIGGER trg_request_active_member_upd
BEFORE UPDATE ON item_request
FOR EACH ROW
BEGIN
  IF NEW.requested_by <> OLD.requested_by
     AND NOT EXISTS (SELECT 1 FROM member WHERE person_id = NEW.requested_by AND is_active = TRUE) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Only an active member may own a request.';
  END IF;
END$$

-- Consumables are never returned, so they carry no due date or return time.
CREATE TRIGGER trg_line_consumable_ins
BEFORE INSERT ON request_line
FOR EACH ROW
BEGIN
  IF (NEW.due_date IS NOT NULL OR NEW.returned_at IS NOT NULL)
     AND (SELECT item_type FROM item WHERE item_id = NEW.item_id) = 'consumable' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Consumables cannot have a due date or return time.';
  END IF;
END$$

CREATE TRIGGER trg_line_consumable_upd
BEFORE UPDATE ON request_line
FOR EACH ROW
BEGIN
  IF (NEW.due_date IS NOT NULL OR NEW.returned_at IS NOT NULL)
     AND (SELECT item_type FROM item WHERE item_id = NEW.item_id) = 'consumable' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Consumables cannot have a due date or return time.';
  END IF;
END$$

DELIMITER ;

--  VIEWS: calculated values (not stored, so they never drift)

-- Current quantity available for every item.
--   tool:       quantity_total + adjustments - units currently out (not yet returned)
--   consumable: quantity_total + restocks + adjustments - everything issued
CREATE OR REPLACE VIEW v_item_stock AS
SELECT
  i.item_id,
  i.name,
  i.item_type,
  i.reorder_level,
  i.is_active,
  CAST(i.quantity_total AS SIGNED) + COALESCE(r.restocked, 0) + COALESCE(a.adjusted, 0) AS quantity_total_current,
  CASE
    WHEN i.item_type = 'consumable'
      THEN CAST(i.quantity_total AS SIGNED) + COALESCE(r.restocked, 0) + COALESCE(a.adjusted, 0) - COALESCE(l.issued, 0)
    ELSE CAST(i.quantity_total AS SIGNED) + COALESCE(a.adjusted, 0) - COALESCE(l.out_qty, 0)
  END AS quantity_available
FROM item i
LEFT JOIN (
  SELECT item_id, SUM(quantity) AS restocked
  FROM restock
  GROUP BY item_id
) r ON r.item_id = i.item_id
LEFT JOIN (
  SELECT item_id, SUM(quantity_delta) AS adjusted
  FROM stock_adjustment
  GROUP BY item_id
) a ON a.item_id = i.item_id
LEFT JOIN (
  SELECT rl.item_id,
         SUM(rl.quantity) AS issued,
         SUM(CASE WHEN rl.returned_at IS NULL THEN rl.quantity ELSE 0 END) AS out_qty
  FROM request_line rl
  JOIN item_request q ON q.request_id = rl.request_id
  WHERE q.status IN ('approved', 'picked_up', 'completed')
  GROUP BY rl.item_id
) l ON l.item_id = i.item_id;

-- Active items at or below their reorder level.
CREATE OR REPLACE VIEW v_low_stock AS
SELECT item_id, name, item_type, quantity_available, reorder_level
FROM v_item_stock
WHERE is_active = TRUE
  AND reorder_level IS NOT NULL
  AND quantity_available <= reorder_level;

-- Tools that are currently out, with who has them and whether they are overdue.
CREATE OR REPLACE VIEW v_open_loans AS
SELECT
  rl.line_id,
  q.request_id,
  p.first_name,
  p.last_name,
  p.student_id,
  p.contact_number,
  i.name AS item_name,
  rl.quantity,
  q.decided_at AS borrowed_at,
  rl.due_date,
  (rl.due_date < CURDATE()) AS is_overdue
FROM request_line rl
JOIN item_request q ON q.request_id = rl.request_id
JOIN person p       ON p.person_id  = q.requested_by
JOIN item i         ON i.item_id    = rl.item_id
WHERE i.item_type = 'tool'
  AND q.status IN ('approved', 'picked_up')
  AND rl.returned_at IS NULL;

--  starter data

INSERT IGNORE INTO role (name, can_approve) VALUES
  ('Member',    FALSE),
  ('Officer',   TRUE),
  ('President', TRUE),
  ('Adviser',   TRUE);

INSERT IGNORE INTO purpose (name) VALUES
  ('Meeting'),
  ('Project work'),
  ('Workshop'),
  ('Tool use'),
  ('Study'),
  ('Visit');

INSERT IGNORE INTO category (name) VALUES
  ('Hand tools'),
  ('Power tools'),
  ('Electronics'),
  ('Measuring instruments'),
  ('Cutting consumables'),
  ('Soldering consumables');

-- Website accounts are separate credentials linked one-to-one to a member.
CREATE TABLE IF NOT EXISTS officer_account (
  person_id       INT UNSIGNED NOT NULL,
  email           VARCHAR(100) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  is_active       BOOLEAN NOT NULL DEFAULT TRUE,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at   DATETIME NULL,
  PRIMARY KEY (person_id),
  UNIQUE KEY uq_officer_account_email (email),
  CONSTRAINT fk_officer_account_member FOREIGN KEY (person_id) REFERENCES member (person_id)
);

-- Auditable history of each role assignment, including the actor and time.
CREATE TABLE IF NOT EXISTS member_role_change (
  role_change_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  person_id      INT UNSIGNED NOT NULL,
  old_role_id    INT UNSIGNED NOT NULL,
  new_role_id    INT UNSIGNED NOT NULL,
  changed_by     INT UNSIGNED NOT NULL,
  changed_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (role_change_id),
  KEY idx_role_change_person_time (person_id, changed_at),
  KEY idx_role_change_actor (changed_by),
  CONSTRAINT fk_role_change_member FOREIGN KEY (person_id) REFERENCES member (person_id),
  CONSTRAINT fk_role_change_old FOREIGN KEY (old_role_id) REFERENCES role (role_id),
  CONSTRAINT fk_role_change_new FOREIGN KEY (new_role_id) REFERENCES role (role_id),
  CONSTRAINT fk_role_change_actor FOREIGN KEY (changed_by) REFERENCES member (person_id)
);

-- Only a SHA-256 digest is stored; the emailed bearer token is single use.
CREATE TABLE IF NOT EXISTS officer_invite (
  invite_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  person_id   INT UNSIGNED NOT NULL,
  email       VARCHAR(100) NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  created_by  INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  revoked_at  DATETIME NULL,
  PRIMARY KEY (invite_id),
  UNIQUE KEY uq_officer_invite_token (token_hash),
  KEY idx_officer_invite_member (person_id, created_at),
  KEY idx_officer_invite_expiry (expires_at, used_at, revoked_at),
  CONSTRAINT fk_officer_invite_member FOREIGN KEY (person_id) REFERENCES member (person_id),
  CONSTRAINT fk_officer_invite_creator FOREIGN KEY (created_by) REFERENCES member (person_id)
);

-- Applications are retained independently from membership until accepted.
CREATE TABLE IF NOT EXISTS application (
  application_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id         VARCHAR(20) NOT NULL,
  full_name          VARCHAR(100) NOT NULL,
  applicant_first_name VARCHAR(50) NULL,
  applicant_last_name  VARCHAR(50) NULL,
  email              VARCHAR(100) NOT NULL,
  contact_number     VARCHAR(20) NULL,
  facebook_url       VARCHAR(255) NULL,
  course             VARCHAR(100) NOT NULL,
  year_section       VARCHAR(30) NOT NULL,
  preferred_committee VARCHAR(100) NOT NULL,
  reason             TEXT NOT NULL,
  recruitment_cycle  VARCHAR(40) NOT NULL,
  status             ENUM('new','reviewing','accepted','rejected') NOT NULL DEFAULT 'new',
  submitted_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by        INT UNSIGNED NULL,
  reviewed_at        DATETIME NULL,
  review_notes       VARCHAR(500) NULL,
  member_person_id   INT UNSIGNED NULL,
  PRIMARY KEY (application_id),
  UNIQUE KEY uq_application_student_cycle (student_id, recruitment_cycle),
  KEY idx_application_member_person (member_person_id),
  KEY idx_application_status_date (status, submitted_at),
  CONSTRAINT fk_application_reviewer FOREIGN KEY (reviewed_by) REFERENCES member (person_id),
  CONSTRAINT fk_application_member FOREIGN KEY (member_person_id) REFERENCES member (person_id)
);

-- Add member-onboarding fields to application tables created by older imports.
DELIMITER $$
DROP PROCEDURE IF EXISTS migrate_application_membership$$
CREATE PROCEDURE migrate_application_membership()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'application'
                   AND column_name = 'contact_number') THEN
    ALTER TABLE application ADD COLUMN contact_number VARCHAR(20) NULL AFTER email;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'application'
                   AND column_name = 'applicant_first_name') THEN
    ALTER TABLE application ADD COLUMN applicant_first_name VARCHAR(50) NULL AFTER full_name;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'application'
                   AND column_name = 'applicant_last_name') THEN
    ALTER TABLE application ADD COLUMN applicant_last_name VARCHAR(50) NULL AFTER applicant_first_name;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'application'
                   AND column_name = 'facebook_url') THEN
    ALTER TABLE application ADD COLUMN facebook_url VARCHAR(255) NULL AFTER contact_number;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'application'
                   AND column_name = 'member_person_id') THEN
    ALTER TABLE application ADD COLUMN member_person_id INT UNSIGNED NULL AFTER review_notes;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'application'
                   AND index_name = 'idx_application_member_person') THEN
    ALTER TABLE application ADD KEY idx_application_member_person (member_person_id);
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'application'
               AND index_name = 'uq_application_member_person') THEN
    ALTER TABLE application DROP INDEX uq_application_member_person;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints
                 WHERE constraint_schema = DATABASE() AND table_name = 'application'
                   AND constraint_name = 'fk_application_member') THEN
    ALTER TABLE application ADD CONSTRAINT fk_application_member
      FOREIGN KEY (member_person_id) REFERENCES member (person_id);
  END IF;
END$$
CALL migrate_application_membership()$$
DROP PROCEDURE migrate_application_membership$$
DELIMITER ;

-- Keep existing contacts and permit accepted applicants with no phone number.
DELIMITER $$
DROP PROCEDURE IF EXISTS migrate_optional_person_contact$$
CREATE PROCEDURE migrate_optional_person_contact()
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'person'
               AND column_name = 'contact_number' AND is_nullable = 'NO') THEN
    ALTER TABLE person MODIFY contact_number VARCHAR(20) NULL;
  END IF;
END$$
CALL migrate_optional_person_contact()$$
DROP PROCEDURE migrate_optional_person_contact$$
DELIMITER ;

-- News posts maintained by officers.
CREATE TABLE IF NOT EXISTS post (
  post_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title        VARCHAR(150) NOT NULL,
  category     ENUM('Competition','Progress report','Workshop','Announcement','Recruitment') NOT NULL,
  summary      VARCHAR(255) NULL,
  body         TEXT NOT NULL,
  cover_image  VARCHAR(255) NULL,
  cover_alt    VARCHAR(255) NULL,
  caption_by   VARCHAR(100) NULL,
  status       ENUM('draft','published') NOT NULL DEFAULT 'draft',
  published_at DATETIME NULL,
  created_by   INT UNSIGNED NULL,
  PRIMARY KEY (post_id),
  KEY idx_post_status_date (status, published_at),
  CONSTRAINT fk_post_created_by FOREIGN KEY (created_by) REFERENCES member (person_id)
);

-- One active recruitment cycle is managed by officers in the admin area.
CREATE TABLE IF NOT EXISTS recruitment_settings (
  settings_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  cycle_key   VARCHAR(40) NOT NULL,
  display_name VARCHAR(80) NOT NULL,
  opens_at    DATETIME NOT NULL,
  closes_at   DATETIME NOT NULL,
  is_enabled  BOOLEAN NOT NULL DEFAULT FALSE,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (settings_id),
  CONSTRAINT chk_recruitment_singleton CHECK (settings_id = 1),
  CONSTRAINT chk_recruitment_dates CHECK (closes_at > opens_at),
  CONSTRAINT fk_recruitment_updated_by FOREIGN KEY (updated_by) REFERENCES member (person_id)
);

-- Timed QR attendance sessions opened by officers.
CREATE TABLE IF NOT EXISTS attendance_session (
  session_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_title VARCHAR(80)  NOT NULL,
  purpose_id  INT UNSIGNED NOT NULL,
  token       CHAR(32)     NOT NULL,
  opens_at    DATETIME     NOT NULL,
  closes_at   DATETIME     NOT NULL,
  closed_at   DATETIME     NULL,
  created_by  INT UNSIGNED NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (session_id),
  UNIQUE KEY uq_att_session_token (token),
  KEY idx_att_session_window (closed_at, closes_at, created_at),
  CONSTRAINT chk_att_session_dates CHECK (closes_at > opens_at),
  CONSTRAINT fk_att_session_purpose FOREIGN KEY (purpose_id) REFERENCES purpose (purpose_id),
  CONSTRAINT fk_att_session_creator FOREIGN KEY (created_by) REFERENCES member (person_id)
);

-- Link QR check-ins to their session and prevent duplicate scans per session.
DELIMITER $$
DROP PROCEDURE IF EXISTS migrate_attendance_sessions$$
CREATE PROCEDURE migrate_attendance_sessions()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'attendance'
                   AND column_name = 'session_id') THEN
    ALTER TABLE attendance ADD COLUMN session_id INT UNSIGNED NULL AFTER notes;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'attendance'
                   AND index_name = 'uq_attendance_session_person') THEN
    ALTER TABLE attendance ADD UNIQUE KEY uq_attendance_session_person (session_id, person_id);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.table_constraints
                 WHERE constraint_schema = DATABASE() AND table_name = 'attendance'
                   AND constraint_name = 'fk_attendance_session') THEN
    ALTER TABLE attendance ADD CONSTRAINT fk_attendance_session
      FOREIGN KEY (session_id) REFERENCES attendance_session (session_id);
  END IF;
END$$
CALL migrate_attendance_sessions()$$
DROP PROCEDURE migrate_attendance_sessions$$
DELIMITER ;
