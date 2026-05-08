-- ═══════════════════════════════════════════════════════════════════════
-- CAMPUS CONNECT — Complete Database Schema (Single File)
-- Includes all migrations: eligibility fix, officer deletion, end_date
-- ═══════════════════════════════════════════════════════════════════════

SET FOREIGN_KEY_CHECKS = 0;



DROP DATABASE IF EXISTS campus_connect;
CREATE DATABASE campus_connect CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_connect;

-- ─── DEPARTMENTS ─────────────────────────────────────────────
CREATE TABLE departments (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  code        VARCHAR(10)  UNIQUE NOT NULL,
  name        VARCHAR(200) UNIQUE NOT NULL,
  description TEXT,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE VIEW colleges AS
  SELECT id, code, name, description, created_at FROM departments;

-- ─── COURSES ─────────────────────────────────────────────────
CREATE TABLE courses (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(30)  UNIQUE NOT NULL,
  name          VARCHAR(200) NOT NULL,
  level         ENUM('undergraduate','associate','diploma','graduate') NOT NULL DEFAULT 'undergraduate',
  department_id INT NOT NULL,
  INDEX idx_dept (department_id),
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
);

-- ─── ORGANIZATIONS ───────────────────────────────────────────
CREATE TABLE organizations (
  id                         INT AUTO_INCREMENT PRIMARY KEY,
  name                       VARCHAR(200) UNIQUE NOT NULL,
  acronym                    VARCHAR(30),
  description                TEXT,
  department_id              INT DEFAULT NULL,
  type                       ENUM('academic','religious','cultural','sports','civic','student_gov') DEFAULT 'academic',
  status                     ENUM('pending','approved','rejected') DEFAULT 'approved',
  requested_by               INT DEFAULT NULL,
  approved_by                INT DEFAULT NULL,
  approved_at                TIMESTAMP NULL DEFAULT NULL,
  reject_reason              TEXT DEFAULT NULL,
  banner_path                VARCHAR(500) DEFAULT NULL,
  auto_approve_max_attendees INT DEFAULT 300,
  auto_approve_days_advance  INT DEFAULT 3,
  auto_approve_open_only     TINYINT DEFAULT 0,
  trust_level                ENUM('standard','trusted','restricted') DEFAULT 'standard',
  created_at                 TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_dept (department_id),
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- ─── USERS ───────────────────────────────────────────────────
CREATE TABLE users (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  username             VARCHAR(50)  UNIQUE NOT NULL,
  email                VARCHAR(100) UNIQUE NOT NULL,
  password             VARCHAR(255) NOT NULL,
  role                 ENUM('student','organizer','officer','staff','admin') DEFAULT 'student',
  full_name            VARCHAR(100),
  student_id           VARCHAR(20)  DEFAULT NULL,
  department_id        INT          DEFAULT NULL,
  org_id               INT          DEFAULT NULL,
  course               VARCHAR(100) DEFAULT NULL,
  course_id            INT          DEFAULT NULL,
  year_level           ENUM('1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate') DEFAULT NULL,
  bio                  TEXT,
  contact              VARCHAR(200),
  status               ENUM('active','suspended') NOT NULL DEFAULT 'active',
  suspended_reason     TEXT    DEFAULT NULL,
  suspended_at         TIMESTAMP NULL DEFAULT NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_dept   (department_id),
  INDEX idx_org    (org_id),
  INDEX idx_course (course_id),
  INDEX idx_role   (role),
  FOREIGN KEY (department_id) REFERENCES departments(id)   ON DELETE SET NULL,
  FOREIGN KEY (org_id)        REFERENCES organizations(id) ON DELETE SET NULL,
  FOREIGN KEY (course_id)     REFERENCES courses(id)       ON DELETE SET NULL
);

-- ─── DEPARTMENT → ORGANIZER MAP ──────────────────────────────
CREATE TABLE dept_organizer_map (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  department_id INT NOT NULL,
  organizer_id  INT NOT NULL,
  assigned_by   INT DEFAULT NULL,
  assigned_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  is_active     TINYINT(1) DEFAULT 1,
  notes         TEXT DEFAULT NULL,
  UNIQUE KEY unique_active_dept (department_id, is_active),
  INDEX idx_organizer (organizer_id),
  FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
  FOREIGN KEY (organizer_id)  REFERENCES users(id)       ON DELETE CASCADE,
  FOREIGN KEY (assigned_by)   REFERENCES users(id)       ON DELETE SET NULL
);

-- ─── EVENTS ──────────────────────────────────────────────────
-- eligibility_type values:
--   open        → any student university-wide
--   department  → all students in allowed_department_id
--   dept_course → students in allowed_department_id + specific courses
--                 (full list in event_course_eligibility)
--   course      → specific course across all departments
--   specific    → specific course + year level
CREATE TABLE events (
  id                    INT AUTO_INCREMENT PRIMARY KEY,
  title                 VARCHAR(200) NOT NULL,
  description           TEXT,
  banner_path           VARCHAR(500) DEFAULT NULL,
  category              VARCHAR(50)  DEFAULT 'General',
  event_date            DATETIME     NOT NULL,
  registration_deadline DATE         DEFAULT NULL,
  location              VARCHAR(200),
  organizer_id          INT,
  requested_by          INT          DEFAULT NULL,
  org_id                INT          DEFAULT NULL,
  department_id         INT          DEFAULT NULL,
  max_attendees         INT          DEFAULT 100,
  eligibility_type      ENUM('open','department','dept_course','course','specific') NOT NULL DEFAULT 'open',
  allowed_department_id INT          DEFAULT NULL,
  allowed_course_id     INT          DEFAULT NULL,
  allowed_year_level    ENUM('1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate') DEFAULT NULL,
  status                ENUM('draft','pending','approved','ongoing','completed','rejected','deleted') DEFAULT 'draft',
  delete_reason         TEXT,
  created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_organizer   (organizer_id),
  INDEX idx_org         (org_id),
  INDEX idx_dept        (department_id),
  INDEX idx_elig_dept   (allowed_department_id),
  INDEX idx_elig_course (allowed_course_id),
  INDEX idx_status      (status),
  INDEX idx_event_date  (event_date),
  FOREIGN KEY (organizer_id)          REFERENCES users(id)         ON DELETE SET NULL,
  FOREIGN KEY (requested_by)          REFERENCES users(id)         ON DELETE SET NULL,
  FOREIGN KEY (org_id)                REFERENCES organizations(id) ON DELETE SET NULL,
  FOREIGN KEY (department_id)         REFERENCES departments(id)   ON DELETE SET NULL,
  FOREIGN KEY (allowed_department_id) REFERENCES departments(id)   ON DELETE SET NULL,
  FOREIGN KEY (allowed_course_id)     REFERENCES courses(id)       ON DELETE SET NULL
);

-- ─── EVENT COURSE ELIGIBILITY ────────────────────────────────
-- Junction table: one row per (event, course) when eligibility_type
-- is 'dept_course'. Supports multi-course selection.
-- allowed_course_id on events = first course for backward compat.
CREATE TABLE event_course_eligibility (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  event_id  INT NOT NULL,
  course_id INT NOT NULL,
  UNIQUE KEY unique_event_course (event_id, course_id),
  INDEX idx_event  (event_id),
  INDEX idx_course (course_id),
  FOREIGN KEY (event_id)  REFERENCES events(id)  ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
);

-- ─── EVENT REQUESTS (Officer → Organizer → Admin) ─────────────
CREATE TABLE event_requests (
  id                    INT AUTO_INCREMENT PRIMARY KEY,
  officer_id            INT NOT NULL,
  org_id                INT NOT NULL,
  department_id         INT NOT NULL,
  title                 VARCHAR(200) NOT NULL,
  description           TEXT,
  category              VARCHAR(50)  DEFAULT 'General',
  event_date            DATETIME     NOT NULL,
  registration_deadline DATE         DEFAULT NULL,
  location              VARCHAR(200),
  max_attendees         INT          DEFAULT 100,
  eligibility_type      ENUM('open','department','dept_course','course','specific') DEFAULT 'open',
  allowed_department_id INT          DEFAULT NULL,
  allowed_course_id     INT          DEFAULT NULL,
  -- allowed_year_level: stores year level string OR JSON array of course ids
  -- when multi-course is selected (legacy repurpose, kept for compatibility)
  allowed_year_level    VARCHAR(500) DEFAULT NULL,
  organizer_status      ENUM('pending','approved','rejected') DEFAULT 'pending',
  organizer_note        TEXT         DEFAULT NULL,
  organizer_id          INT          DEFAULT NULL,
  organizer_reviewed_at TIMESTAMP    NULL DEFAULT NULL,
  admin_status          ENUM('pending','approved','rejected') DEFAULT 'pending',
  admin_note            TEXT         DEFAULT NULL,
  admin_reviewed_at     TIMESTAMP    NULL DEFAULT NULL,
  auto_approved         TINYINT(1)   DEFAULT 0,
  requires_admin_review TINYINT(1)   DEFAULT 1,
  flag_reason           VARCHAR(300) DEFAULT NULL,
  banner_path           VARCHAR(500) DEFAULT NULL,
  converted_event_id    INT          DEFAULT NULL,
  created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_officer      (officer_id),
  INDEX idx_org          (org_id),
  INDEX idx_dept         (department_id),
  INDEX idx_org_status   (organizer_status),
  INDEX idx_admin_status (admin_status),
  FOREIGN KEY (officer_id)            REFERENCES users(id)         ON DELETE CASCADE,
  FOREIGN KEY (org_id)                REFERENCES organizations(id) ON DELETE CASCADE,
  FOREIGN KEY (department_id)         REFERENCES departments(id)   ON DELETE CASCADE,
  FOREIGN KEY (organizer_id)          REFERENCES users(id)         ON DELETE SET NULL,
  FOREIGN KEY (allowed_department_id) REFERENCES departments(id)   ON DELETE SET NULL,
  FOREIGN KEY (allowed_course_id)     REFERENCES courses(id)       ON DELETE SET NULL,
  FOREIGN KEY (converted_event_id)    REFERENCES events(id)        ON DELETE SET NULL
);

-- ─── EVENT REQUEST COURSE ELIGIBILITY ────────────────────────
-- Mirror of event_course_eligibility for event_requests.
CREATE TABLE event_request_course_eligibility (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  request_id INT NOT NULL,
  course_id  INT NOT NULL,
  UNIQUE KEY unique_req_course (request_id, course_id),
  INDEX idx_request (request_id),
  INDEX idx_course  (course_id),
  FOREIGN KEY (request_id) REFERENCES event_requests(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id)  REFERENCES courses(id)        ON DELETE CASCADE
);

-- ─── EVENT GALLERY ───────────────────────────────────────────
CREATE TABLE event_gallery (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  event_id    INT          NOT NULL,
  file_path   VARCHAR(500) NOT NULL,
  caption     VARCHAR(255) DEFAULT NULL,
  sort_order  SMALLINT     NOT NULL DEFAULT 0,
  uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_event (event_id),
  FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
);

-- ─── EVENT ATTACHMENTS ───────────────────────────────────────
CREATE TABLE event_attachments (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  event_id      INT          NOT NULL,
  file_path     VARCHAR(500) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  file_size     INT          DEFAULT 0,
  mime_type     VARCHAR(100) DEFAULT NULL,
  uploaded_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_event (event_id),
  FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
);

-- ─── DELETION REQUESTS ───────────────────────────────────────
CREATE TABLE deletion_requests (
  id                    INT AUTO_INCREMENT PRIMARY KEY,
  event_id              INT NOT NULL,
  organizer_id          INT NULL,                -- NULL when officer-initiated
  requested_by_role     ENUM('organizer','officer') NOT NULL DEFAULT 'organizer',
  officer_id            INT NULL,               -- set when officer initiates
  officer_note          TEXT NULL,
  organizer_status      ENUM('pending','approved','rejected','forwarded') NULL DEFAULT NULL,
  organizer_reviewed_at TIMESTAMP NULL DEFAULT NULL,
  organizer_note        TEXT NULL,
  reason                TEXT NOT NULL,
  status                ENUM('pending','approved','rejected') DEFAULT 'pending',
  admin_note            TEXT NULL,
  created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  resolved_at           TIMESTAMP NULL,
  INDEX idx_status  (status),
  INDEX idx_event   (event_id),
  INDEX idx_officer (officer_id),
  INDEX idx_role    (requested_by_role),
  FOREIGN KEY (event_id)     REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (organizer_id) REFERENCES users(id)  ON DELETE SET NULL,
  FOREIGN KEY (officer_id)   REFERENCES users(id)  ON DELETE SET NULL
);

-- ─── REGISTRATIONS ───────────────────────────────────────────
CREATE TABLE registrations (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  user_id         INT,
  event_id        INT,
  registered_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  approval_status ENUM('pending','approved','rejected') DEFAULT 'approved',
  approval_note   TEXT      DEFAULT NULL,
  approved_by     INT       DEFAULT NULL,
  approved_at     TIMESTAMP NULL DEFAULT NULL,
  INDEX idx_user  (user_id),
  INDEX idx_event (event_id),
  FOREIGN KEY (user_id)     REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (event_id)    REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (approved_by) REFERENCES users(id)  ON DELETE SET NULL,
  UNIQUE KEY unique_registration (user_id, event_id)
);

-- ─── SAVED EVENTS ────────────────────────────────────────────
CREATE TABLE saved_events (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  user_id  INT,
  event_id INT,
  saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user  (user_id),
  INDEX idx_event (event_id),
  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
  UNIQUE KEY unique_saved (user_id, event_id)
);

-- ─── ANNOUNCEMENTS ───────────────────────────────────────────
CREATE TABLE announcements (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  title      VARCHAR(200) NOT NULL,
  content    TEXT         NOT NULL,
  created_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ─── NOTIFICATIONS ───────────────────────────────────────────
CREATE TABLE notifications (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT,
  message    TEXT NOT NULL,
  type       ENUM('event','announcement','system') DEFAULT 'system',
  is_read    TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user    (user_id),
  INDEX idx_is_read (is_read),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ─── EVENT OFFICER ASSIGNMENTS ───────────────────────────────
CREATE TABLE event_officer (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  event_id    INT NOT NULL,
  officer_id  INT NOT NULL,
  assigned_by INT NOT NULL,
  assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_event   (event_id),
  INDEX idx_officer (officer_id),
  FOREIGN KEY (event_id)    REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (officer_id)  REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (assigned_by) REFERENCES users(id)  ON DELETE CASCADE,
  UNIQUE KEY one_officer_per_event (event_id, officer_id)
);

-- ─── ATTENDANCE ──────────────────────────────────────────────
CREATE TABLE attendance (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  event_id         INT NOT NULL,
  user_id          INT NOT NULL,
  time_in          DATETIME DEFAULT NULL,
  time_out         DATETIME DEFAULT NULL,
  marked_by        INT DEFAULT NULL,
  certificate_sent TINYINT(1) DEFAULT 0,
  sent_at          DATETIME DEFAULT NULL,
  INDEX idx_event (event_id),
  INDEX idx_user  (user_id),
  FOREIGN KEY (event_id)  REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)   REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (marked_by) REFERENCES users(id)  ON DELETE SET NULL,
  UNIQUE KEY unique_attendance (event_id, user_id)
);

-- ─── QR / ATTENDANCE TOKENS ──────────────────────────────────
CREATE TABLE attendance_tokens (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  event_id   INT NOT NULL,
  user_id    INT NOT NULL,
  token      VARCHAR(64) UNIQUE NOT NULL,
  used       TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_token (token),
  FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
  UNIQUE KEY unique_token (event_id, user_id)
);

-- ─── EVENT ANNOUNCEMENTS (broadcast to participants) ─────────
CREATE TABLE event_announcements (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  event_id        INT NOT NULL,
  sender_id       INT NOT NULL,
  subject         VARCHAR(200) NOT NULL,
  message         TEXT NOT NULL,
  recipient_count INT DEFAULT 0,
  sent_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_event (event_id),
  FOREIGN KEY (event_id)  REFERENCES events(id) ON DELETE CASCADE,
  FOREIGN KEY (sender_id) REFERENCES users(id)  ON DELETE CASCADE
);

-- ─── LOGIN HISTORY ───────────────────────────────────────────
CREATE TABLE login_history (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  ip_address VARCHAR(45),
  user_agent TEXT,
  status     ENUM('success','failed') DEFAULT 'success',
  logged_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user      (user_id),
  INDEX idx_logged_at (logged_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ─── AUDIT LOGS ──────────────────────────────────────────────
CREATE TABLE audit_logs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  actor_id     INT DEFAULT NULL,
  actor_name   VARCHAR(100) DEFAULT NULL,
  action       VARCHAR(80)  NOT NULL,
  target_type  VARCHAR(50)  DEFAULT NULL,
  target_id    INT          DEFAULT NULL,
  target_label VARCHAR(200) DEFAULT NULL,
  detail       TEXT         DEFAULT NULL,
  ip_address   VARCHAR(45)  DEFAULT NULL,
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_actor  (actor_id),
  INDEX idx_action (action),
  INDEX idx_target (target_type, target_id),
  INDEX idx_ts     (created_at),
  FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ─── HELPER VIEWS ─────────────────────────────────────────────
CREATE OR REPLACE VIEW v_dept_request_queue AS
SELECT
  er.id, er.title, er.event_date, er.max_attendees,
  er.organizer_status, er.admin_status,
  er.auto_approved, er.requires_admin_review, er.flag_reason, er.created_at,
  su.full_name AS staff_name, su.id AS officer_id,
  d.id AS department_id, d.name AS department_name, d.code AS dept_code,
  o.name AS org_name, o.acronym AS org_acronym, o.trust_level
FROM event_requests er
JOIN users         su ON er.officer_id    = su.id
JOIN departments   d  ON er.department_id = d.id
JOIN organizations o  ON er.org_id        = o.id;

CREATE OR REPLACE VIEW v_dept_organizers AS
SELECT
  dom.id AS map_id, dom.department_id,
  d.code AS dept_code, d.name AS dept_name,
  dom.organizer_id,
  u.full_name AS organizer_name, u.email AS organizer_email, u.status AS organizer_status,
  dom.assigned_at, dom.is_active
FROM dept_organizer_map dom
JOIN departments d ON dom.department_id = d.id
JOIN users       u ON dom.organizer_id  = u.id
WHERE dom.is_active = 1;

-- ─── ELIGIBILITY SUMMARY VIEW ─────────────────────────────────
-- Human-readable eligibility label per event.
-- course_count = number of rows in event_course_eligibility.
CREATE OR REPLACE VIEW v_event_eligibility AS
SELECT
  e.id AS event_id,
  e.eligibility_type,
  e.allowed_department_id,
  d.code AS dept_code,
  d.name AS dept_name,
  e.allowed_course_id,
  c.code AS course_code,
  c.name AS course_name,
  e.allowed_year_level,
  CASE
    WHEN e.eligibility_type = 'open'
      THEN 'Open to all students'
    WHEN e.eligibility_type = 'department'
      THEN CONCAT('All ', d.code, ' students (any course)')
    WHEN e.eligibility_type = 'dept_course'
      THEN CONCAT(d.code, ' — selected courses',
                  IFNULL(CONCAT(' (', e.allowed_year_level, ')'), ''))
    WHEN e.eligibility_type = 'course'
      THEN CONCAT('All students in ', c.code)
    WHEN e.eligibility_type = 'specific'
      THEN CONCAT(c.code, ' — ', e.allowed_year_level)
    ELSE 'Unknown'
  END AS eligibility_label,
  (SELECT COUNT(*) FROM event_course_eligibility ece WHERE ece.event_id = e.id) AS course_count
FROM events e
LEFT JOIN departments d ON e.allowed_department_id = d.id
LEFT JOIN courses     c ON e.allowed_course_id     = c.id;

-- SEED DATA — Departments / Colleges
-- ============================================================

INSERT INTO colleges (code, name, description) VALUES
('CAS',  'College of Arts and Sciences',                    'Offers programs in humanities, social sciences, natural sciences, and mathematics'),
('CBA',  'College of Business Administration',              'Prepares students for careers in business, management, and entrepreneurship'),
('CED',  'College of Education',                            'Trains future educators and school administrators'),
('COE', 'College of Engineering and Technology',           'Provides engineering and technology programs'),
('CCS',  'College of Computing Studies',                    'Offers computing programs from associate degrees to graduate-level studies'),
('CLAW', 'College of Law',                                  'Offers Juris Doctor and other law programs'),
('CMED', 'College of Medicine',                             'Trains future doctors and medical professionals'),
('CN',   'College of Nursing',                              'Prepares students for the nursing profession'),
('CPT',  'College of Physical Therapy',                     'Trains physical therapy practitioners'),
('CRIM', 'College of Criminology',                          'Offers criminology and forensic science programs'),
('CSSP', 'College of Social Sciences and Philosophy',       'Focuses on social sciences, psychology, and philosophy'),
('CSSD', 'College of Social Work and Community Development','Focuses on social welfare and community programs'),
('CTE',  'College of Teacher Education',                    'Specializes in teacher training and pedagogy'),
('CVE',  'College of Veterinary Medicine',                  'Trains veterinary medicine practitioners'),
('GRAD', 'Graduate School',                                 'Offers masters and doctoral programs across disciplines');

-- ============================================================
-- SEED DATA — Courses
-- Each department has its own set. CCS uses the full official
-- WMSU CCS programme catalogue (undergraduate → associate →
-- diploma → graduate).
-- ============================================================

-- ── CCS — College of Computing Studies ──────────────────────
-- Undergraduate (4-year)
INSERT INTO courses (code, name, level, department_id) VALUES
('BSCS',  'Bachelor of Science in Computer Science',    'undergraduate', (SELECT id FROM departments WHERE code='CCS')),
('BSIT',  'Bachelor of Science in Information Technology', 'undergraduate', (SELECT id FROM departments WHERE code='CCS')),

('ACT-AD','Associate in Computer Technology ', 'associate', (SELECT id FROM departments WHERE code='CCS')),
('ACT-N', 'Associate in Computer Technology ', 'associate', (SELECT id FROM departments WHERE code='CCS')),

('DCT',   'Diploma in Computer Technology',             'diploma',       (SELECT id FROM departments WHERE code='CCS')),

('MIT',   'Master in Information Technology',           'graduate',      (SELECT id FROM departments WHERE code='CCS'));

-- ── CBA — College of Business Administration ─────────────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSBA',  'Bachelor of Science in Business Administration', 'undergraduate', (SELECT id FROM departments WHERE code='CBA')),
('BSA',   'Bachelor of Science in Accountancy',             'undergraduate', (SELECT id FROM departments WHERE code='CBA')),
('BSEM',  'Bachelor of Science in Entrepreneurship Management', 'undergraduate', (SELECT id FROM departments WHERE code='CBA'));

-- ── CED — College of Education ───────────────────────────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSED',  'Bachelor of Secondary Education',  'undergraduate', (SELECT id FROM departments WHERE code='CED')),
('BEED',  'Bachelor of Elementary Education', 'undergraduate', (SELECT id FROM departments WHERE code='CED'));

-- ── COE — College of Engineering and Technology ─────────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSCE',  'Bachelor of Science in Civil Engineering',        'undergraduate', (SELECT id FROM departments WHERE code='COE')),
('BSME',  'Bachelor of Science in Mechanical Engineering',   'undergraduate', (SELECT id FROM departments WHERE code='COE')),
('BSEE',  'Bachelor of Science in Electrical Engineering',   'undergraduate', (SELECT id FROM departments WHERE code='COE')),
('BSECE', 'Bachelor of Science in Electronics Engineering',  'undergraduate', (SELECT id FROM departments WHERE code='COE'));

-- ── CN — College of Nursing ──────────────────────────────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSN',   'Bachelor of Science in Nursing', 'undergraduate', (SELECT id FROM departments WHERE code='CN'));

-- ── CRIM — College of Criminology ────────────────────────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSCRIM','Bachelor of Science in Criminology', 'undergraduate', (SELECT id FROM departments WHERE code='CRIM'));

-- ── CSSP — College of Social Sciences and Philosophy ─────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSPSYCH','Bachelor of Science in Psychology', 'undergraduate', (SELECT id FROM departments WHERE code='CSSP')),
('BSSW',   'Bachelor of Science in Social Work','undergraduate', (SELECT id FROM departments WHERE code='CSSP'));

-- ── CAS — College of Arts and Sciences ───────────────────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSMATH','Bachelor of Science in Mathematics', 'undergraduate', (SELECT id FROM departments WHERE code='CAS')),
('BSBIO', 'Bachelor of Science in Biology',     'undergraduate', (SELECT id FROM departments WHERE code='CAS')),
('BSCHEM','Bachelor of Science in Chemistry',   'undergraduate', (SELECT id FROM departments WHERE code='CAS'));

-- ── CTE — College of Teacher Education ───────────────────────
INSERT INTO courses (code, name, level, department_id) VALUES
('BSPE',  'Bachelor of Science in Physical Education',    'undergraduate', (SELECT id FROM departments WHERE code='CTE')),
('BSNEd', 'Bachelor of Science in Non-Formal Education',  'undergraduate', (SELECT id FROM departments WHERE code='CTE'));

-- ============================================================
-- SEED DATA — Organizations
-- ============================================================

INSERT INTO organizations (name, acronym, description, department_id, type, status, auto_approve_max_attendees, trust_level) VALUES
('Supreme Student Council',           'SSC',  'The highest governing body of students in WMSU',                              NULL, 'student_gov', 'approved', 600, 'trusted'),
('WMSU Cultural Dance Troupe',        'CDT',  'Preserves and promotes Filipino cultural dances and heritage performances',    NULL, 'cultural',    'approved', 600, 'trusted'),
('WMSU Chorale',                       NULL,  'Official choral ensemble of Western Mindanao State University',                NULL, 'cultural',    'approved', 600, 'trusted'),
('Sigma Delta Phi',                    NULL,  'Official student literary and journalistic organization of WMSU',              NULL, 'cultural',    'approved', 300, 'standard'),
('WMSU Campus Ministry',              'CM',   'Catholic campus ministry providing faith formation and community service',     NULL, 'religious',   'approved', 300, 'standard'),
('Baptist Student Union',             'BSU',  'Christian student fellowship and ministry for Baptist students in WMSU',       NULL, 'religious',   'approved', 300, 'standard'),
('WMSU Jaguars Athletic Association', 'WJAA', 'Umbrella sports organization representing WMSU athletes',                      NULL, 'sports',      'approved', 600, 'trusted'),
('ROTC Corps',                        'ROTC', 'Reserve Officers Training Corps unit for civic welfare and leadership',        NULL, 'civic',       'approved', 600, 'trusted'),
('Computer Science Society',          'CCS',  'Official organization of computing students in WMSU',                          (SELECT id FROM departments WHERE code='CCS'),  'academic', 'approved', 300, 'standard'),
('Institute of Computing and Engineering Students', 'ICES', 'Official student organization of engineering students in WMSU',               (SELECT id FROM departments WHERE code='COE'), 'academic', 'approved', 300, 'standard'),
('Nursing Student Association',       'NSA',  'Official student organization of nursing students in WMSU',                    (SELECT id FROM departments WHERE code='CN'),   'academic', 'approved', 300, 'standard'),
('Future Educators Association',      'FEA',  'Organization for teacher education students promoting teaching excellence',    (SELECT id FROM departments WHERE code='CTE'),  'academic', 'approved', 300, 'standard'),
('Junior Criminologists Association', 'JCA',  'Professional organization for criminal justice students of WMSU',              (SELECT id FROM departments WHERE code='CRIM'), 'academic', 'approved', 300, 'standard');

-- ============================================================
-- SEED DATA — Users
-- Password reference:
--   admin                    → admin123
--   ccs.organizer / coe.organizer → organizer123
--   ccs.officer   / coe.officer   → officer123
--   all students             → student123
-- Officer accounts have must_change_password=1
-- ============================================================

INSERT INTO users (username, email, password, role, full_name, department_id, org_id, course, course_id, year_level, must_change_password) VALUES

-- ── ADMIN ────────────────────────────────────────────────────
('admin',
 'admin@wmsu.edu.ph',
 '$2y$12$t61QjOGIp4Clmv/r9dHN9eRHuw1osMiuRrLHB8nxtAkJ86zYmlMfW',
 'admin', 'Administrator', NULL, NULL, NULL, NULL, NULL, 0),

-- ── CCS — College of Computing Studies ───────────────────────
('ccs.organizer',
 'ccs.organizer@wmsu.edu.ph',
 '$2y$12$w04zaLJge8uD.m0fdDitLON4t3bsThj6fnAjaoyb/6NK4EZje1Fz.',
 'organizer', 'Carlo M. Santos',
 (SELECT id FROM departments WHERE code='CCS'),
 (SELECT id FROM organizations WHERE acronym='CCS'),
 'Bachelor of Science in Information Technology',
 (SELECT id FROM courses WHERE code='BSIT'), NULL, 0),

('ccs.officer',
 'ccs.officer@wmsu.edu.ph',
 '$2y$12$VJ1LaThUYzX3muTIgJkEQ.jJTg4KaMkAaBSSe3uUk6QXhW9CEaWCu',
 'officer', 'Mark A. Villanueva',
 (SELECT id FROM departments WHERE code='CCS'),
 (SELECT id FROM organizations WHERE acronym='CCS'),
 NULL, NULL, NULL, 1),

-- ── COE — College of Engineering and Technology ──────────────
('coe.organizer',
 'coe.organizer@wmsu.edu.ph',
 '$2y$12$w04zaLJge8uD.m0fdDitLON4t3bsThj6fnAjaoyb/6NK4EZje1Fz.',
 'organizer', 'Engr. Rafael D. Mendoza',
 (SELECT id FROM departments WHERE code='COE'),
 (SELECT id FROM organizations WHERE acronym='ICES'),
 'Bachelor of Science in Civil Engineering',
 (SELECT id FROM courses WHERE code='BSCE'), NULL, 0),

('coe.officer',
 'coe.officer@wmsu.edu.ph',
 '$2y$12$VJ1LaThUYzX3muTIgJkEQ.jJTg4KaMkAaBSSe3uUk6QXhW9CEaWCu',
 'officer', 'Patricia L. Delos Reyes',
 (SELECT id FROM departments WHERE code='COE'),
 (SELECT id FROM organizations WHERE acronym='ICES'),
 NULL, NULL, NULL, 1);

-- ============================================================
-- SEED DATA — Dept-Organizer Map
-- Link organizers to their respective departments
-- ============================================================

INSERT INTO dept_organizer_map (department_id, organizer_id, assigned_by, is_active, notes)
VALUES
(
  (SELECT id FROM departments WHERE code='CCS'),
  (SELECT id FROM users WHERE username='ccs.organizer'),
  (SELECT id FROM users WHERE username='admin'),
  1,
  'Assigned as CCS department organizer for AY 2025-2026'
),
(
  (SELECT id FROM departments WHERE code='COE'),
  (SELECT id FROM users WHERE username='coe.organizer'),
  (SELECT id FROM users WHERE username='admin'),
  1,
  'Assigned as COE department organizer for AY 2025-2026'
);

-- ============================================================
-- SEED DATA — Event Requests
-- ============================================================

-- ── CCS: Staff Mark Villanueva requests CCS Culminating Program ──
INSERT INTO event_requests (
  officer_id, org_id, department_id,
  title, description, category,
  event_date, registration_deadline, location, max_attendees,
  eligibility_type, allowed_department_id,
  organizer_status, organizer_note, organizer_id, organizer_reviewed_at,
  admin_status, admin_note, admin_reviewed_at,
  auto_approved, requires_admin_review
) VALUES (
  (SELECT id FROM users WHERE username='ccs.officer'),
  (SELECT id FROM organizations WHERE acronym='CCS'),
  (SELECT id FROM departments WHERE code='CCS'),
  'CCS Culminating Program 2026',
  'The annual culminating program of the College of Computing Studies showcasing student projects, thesis presentations, and awarding of academic excellence. Open to all CCS students and faculty.',
  'Academic',
  '2026-06-20 08:00:00',
  '2026-06-15',
  'CCS Auditorium, WMSU Main Campus',
  300,
  'department',
  (SELECT id FROM departments WHERE code='CCS'),
  'approved',
  'Event is well-organized and within budget. Approved.',
  (SELECT id FROM users WHERE username='ccs.organizer'),
  '2026-05-02 10:30:00',
  'approved',
  'Approved. Ensure venue is booked at least one week in advance.',
  '2026-05-03 09:00:00',
  0, 1
);

-- ── COE: Staff Patricia Delos Reyes requests Engineering Week ──
INSERT INTO event_requests (
  officer_id, org_id, department_id,
  title, description, category,
  event_date, registration_deadline, location, max_attendees,
  eligibility_type, allowed_department_id,
  organizer_status, organizer_note, organizer_id, organizer_reviewed_at,
  admin_status, admin_note, admin_reviewed_at,
  auto_approved, requires_admin_review
) VALUES (
  (SELECT id FROM users WHERE username='coe.officer'),
  (SELECT id FROM organizations WHERE acronym='ICES'),
  (SELECT id FROM departments WHERE code='COE'),
  'COE Engineering Week 2026',
  'The annual Engineering Week of the College of Engineering and Technology featuring design competitions, technical paper presentations, industry visits, and the induction of new ICES officers. Exclusive to all COE students and faculty.',
  'Academic',
  '2026-07-14 07:30:00',
  '2026-07-08',
  'COE Building Lobby and Function Hall, WMSU Main Campus',
  280,
  'department',
  (SELECT id FROM departments WHERE code='COE'),
  'approved',
  'All activities are properly planned. Approved for department-wide participation.',
  (SELECT id FROM users WHERE username='coe.organizer'),
  '2026-05-10 11:00:00',
  'approved',
  'Approved. Coordinate with the Building Administrator for venue setup.',
  '2026-05-11 08:30:00',
  0, 1
);

-- ============================================================
-- SEED DATA — Events
-- Converted from the approved event requests above.
-- ============================================================

INSERT INTO events (
  title, description, category,
  event_date, registration_deadline, location,
  organizer_id, requested_by, org_id, department_id,
  max_attendees, eligibility_type, allowed_department_id,
  status
) VALUES
-- CCS event
(
  'CCS Culminating Program 2026',
  'The annual culminating program of the College of Computing Studies showcasing student projects, thesis presentations, and awarding of academic excellence. Open to all CCS students and faculty.',
  'Academic',
  '2026-06-20 08:00:00',
  '2026-06-15',
  'CCS Auditorium, WMSU Main Campus',
  (SELECT id FROM users WHERE username='ccs.organizer'),
  (SELECT id FROM users WHERE username='ccs.officer'),
  (SELECT id FROM organizations WHERE acronym='CCS'),
  (SELECT id FROM departments WHERE code='CCS'),
  300, 'department',
  (SELECT id FROM departments WHERE code='CCS'),
  'approved'
),
-- COE event
(
  'COE Engineering Week 2026',
  'The annual Engineering Week of the College of Engineering and Technology featuring design competitions, technical paper presentations, industry visits, and the induction of new ICES officers. Exclusive to all COE students and faculty.',
  'Academic',
  '2026-07-14 07:30:00',
  '2026-07-08',
  'COE Building Lobby and Function Hall, WMSU Main Campus',
  (SELECT id FROM users WHERE username='coe.organizer'),
  (SELECT id FROM users WHERE username='coe.officer'),
  (SELECT id FROM organizations WHERE acronym='ICES'),
  (SELECT id FROM departments WHERE code='COE'),
  280, 'department',
  (SELECT id FROM departments WHERE code='COE'),
  'approved'
);

-- Link event_requests to their converted events
UPDATE event_requests
SET converted_event_id = (SELECT id FROM events WHERE title='CCS Culminating Program 2026')
WHERE title = 'CCS Culminating Program 2026';

UPDATE event_requests
SET converted_event_id = (SELECT id FROM events WHERE title='COE Engineering Week 2026')
WHERE title = 'COE Engineering Week 2026';

-- ============================================================
-- SEED DATA — Announcements
-- ============================================================

INSERT INTO announcements (title, content, created_by) VALUES
('Welcome to CampusConnect WMSU',    'The official CampusConnect portal for Western Mindanao State University is now live. Stay updated with all campus events and activities!', 1),
('Enrollment Schedule AY 2026-2027', 'Enrollment for the First Semester of AY 2026-2027 begins June 15, 2026. Check the Registrar website for your college schedule.',           1),
('WMSU Foundation Week 2026',        'WMSU Foundation Week is set for the last week of June 2026. Various activities are planned by the SSC. Watch for more announcements!',    1);

-- ============================================================
-- SEED DATA — COE Students
-- Password for all students: student123
-- Spread across all 4 COE courses and different year levels
-- ============================================================

INSERT INTO users (username, email, password, role, full_name, department_id, org_id, course, course_id, year_level, must_change_password) VALUES

('rdelossantos',
 'rafael.delossantos@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Rafael B. Delos Santos',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Civil Engineering',
 (SELECT id FROM courses WHERE code='BSCE'), '3rd Year', 0),

('jmendoza',
 'jasmine.mendoza@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Jasmine C. Mendoza',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Civil Engineering',
 (SELECT id FROM courses WHERE code='BSCE'), '2nd Year', 0),

('abuenaventura',
 'antonio.buenaventura@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Antonio R. Buenaventura',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Mechanical Engineering',
 (SELECT id FROM courses WHERE code='BSME'), '4th Year', 0),

('slorenzo',
 'sofia.lorenzo@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Sofia M. Lorenzo',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Mechanical Engineering',
 (SELECT id FROM courses WHERE code='BSME'), '1st Year', 0),

('kaguinaldo',
 'kenneth.aguinaldo@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Kenneth T. Aguinaldo',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Electrical Engineering',
 (SELECT id FROM courses WHERE code='BSEE'), '3rd Year', 0),

('lreyes',
 'lorena.reyes@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Lorena V. Reyes',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Electrical Engineering',
 (SELECT id FROM courses WHERE code='BSEE'), '2nd Year', 0),

('mcabrera',
 'miguel.cabrera@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Miguel A. Cabrera',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Electronics Engineering',
 (SELECT id FROM courses WHERE code='BSECE'), '4th Year', 0),

('nflores',
 'nicole.flores@wmsu.edu.ph',
 '$2y$12$gqY86P9834WzdV3GfIhydeino4mLGmX80FMVQtXWvM5tuaoLeAgZm',
 'student', 'Nicole P. Flores',
 (SELECT id FROM departments WHERE code='COE'), NULL,
 'Bachelor of Science in Electronics Engineering',
 (SELECT id FROM courses WHERE code='BSECE'), '1st Year', 0);

-- ============================================================
-- SEED DATA — Registrations
-- COE students registered to the COE Engineering Week 2026 event
-- ============================================================

INSERT INTO registrations (user_id, event_id)
SELECT u.id, e.id
FROM users u, events e
WHERE u.username IN ('rdelossantos','jmendoza','abuenaventura','slorenzo','kaguinaldo','lreyes','mcabrera','nflores')
  AND e.title = 'COE Engineering Week 2026';

-- ============================================================

-- ============================================================
-- SEED DATA — Audit log bootstrap
-- ============================================================

INSERT INTO audit_logs (actor_id, actor_name, action, target_type, target_label, detail)
VALUES (NULL, 'System', 'system.install', 'db', 'campus_connect', 'Fresh install — wmsu_schema.sql v6 | Passwords: admin=admin123, organizer=organizer123, officer=officer123, student=student123 | Seed: CCS + COE organizers/officers + 8 COE students | 1 event per department via event_request workflow');

-- ═══════════════════════════════════════════════════════════════════════
-- MIGRATIONS (applied on top of base schema)
-- ═══════════════════════════════════════════════════════════════════════

-- 1. Allow allowed_year_level to store JSON for multi-course eligibility
ALTER TABLE event_requests
  MODIFY COLUMN allowed_year_level TEXT DEFAULT NULL;

ALTER TABLE events
  MODIFY COLUMN allowed_year_level TEXT DEFAULT NULL;

-- 2. Officer deletion request support
ALTER TABLE deletion_requests
  ADD COLUMN IF NOT EXISTS requested_by_role ENUM('organizer','officer') NOT NULL DEFAULT 'organizer' AFTER organizer_id,
  ADD COLUMN IF NOT EXISTS officer_id INT NULL AFTER requested_by_role,
  ADD COLUMN IF NOT EXISTS officer_note TEXT NULL AFTER officer_id,
  ADD COLUMN IF NOT EXISTS organizer_status ENUM('pending','approved','rejected','forwarded') NULL DEFAULT NULL AFTER officer_note,
  ADD COLUMN IF NOT EXISTS organizer_reviewed_at TIMESTAMP NULL DEFAULT NULL AFTER organizer_status,
  ADD COLUMN IF NOT EXISTS organizer_note TEXT NULL AFTER organizer_reviewed_at,
  ADD COLUMN IF NOT EXISTS admin_note TEXT NULL AFTER organizer_note;

ALTER TABLE deletion_requests MODIFY COLUMN organizer_id INT NULL;

ALTER TABLE deletion_requests
  ADD CONSTRAINT fk_dr_officer FOREIGN KEY (officer_id) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE deletion_requests ADD INDEX IF NOT EXISTS idx_officer (officer_id);
ALTER TABLE deletion_requests ADD INDEX IF NOT EXISTS idx_role (requested_by_role);

-- 3. End date/time for automatic event status management
--    end_date = when the event ends (status: ongoing → completed automatically)
ALTER TABLE events
  ADD COLUMN end_date DATETIME DEFAULT NULL AFTER event_date;

ALTER TABLE event_requests
  ADD COLUMN end_date DATETIME DEFAULT NULL AFTER event_date;

-- Backfill: give existing events a default end_date of start + 2 hours
UPDATE events SET end_date = DATE_ADD(event_date, INTERVAL 2 HOUR) WHERE end_date IS NULL;

-- 4. Clean up allowed_year_level: remove old JSON hacks, keep only plain year strings
--    Old hack stored JSON like ["year":"1st Year"] or [1,2,3] in allowed_year_level.
--    Now year level is always a plain ENUM string (or NULL). Course IDs go in junction table.
UPDATE events
  SET allowed_year_level = NULL
  WHERE allowed_year_level IS NOT NULL
    AND (allowed_year_level LIKE '[%' OR allowed_year_level LIKE '{%');

UPDATE event_requests
  SET allowed_year_level = NULL
  WHERE allowed_year_level IS NOT NULL
    AND (allowed_year_level LIKE '[%' OR allowed_year_level LIKE '{%');

SET FOREIGN_KEY_CHECKS = 1;

-- ─── ORGANIZATION DELETION REQUESTS ──────────────────────────
-- Added: Organization deletion request tracking for admin review
CREATE TABLE IF NOT EXISTS org_deletion_requests (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  org_id        INT NOT NULL,
  requested_by  INT NULL,                          -- organizer or admin who requested
  reason        TEXT NOT NULL,
  status        ENUM('pending','approved','rejected') DEFAULT 'pending',
  reject_reason TEXT NULL,
  resolved_by   INT NULL,                          -- admin who resolved it
  resolved_at   TIMESTAMP NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_org_del_status (status),
  INDEX idx_org_del_org    (org_id),
  FOREIGN KEY (org_id)       REFERENCES organizations(id) ON DELETE CASCADE,
  FOREIGN KEY (requested_by) REFERENCES users(id)         ON DELETE SET NULL,
  FOREIGN KEY (resolved_by)  REFERENCES users(id)         ON DELETE SET NULL
);

-- Add approved_by column to deletion_requests if not already present (for consistency)
ALTER TABLE deletion_requests
  ADD COLUMN IF NOT EXISTS approved_by INT NULL,
  ADD INDEX IF NOT EXISTS idx_approved_by (approved_by);

-- 5. Add banner_path to event_requests so officer-submitted banners
--    are preserved when the request is converted to a live event.
ALTER TABLE event_requests
  ADD COLUMN IF NOT EXISTS banner_path VARCHAR(500) DEFAULT NULL AFTER flag_reason;
