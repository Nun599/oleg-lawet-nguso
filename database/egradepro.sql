-- EGRADEPRO Database
-- AI-Assisted Grading and Enrollment Management System

CREATE DATABASE IF NOT EXISTS egradepro;
USE egradepro;

-- ============================================
-- ROLES TABLE
-- ============================================
CREATE TABLE roles (
    role_id INT PRIMARY KEY AUTO_INCREMENT,
    role_name VARCHAR(50) UNIQUE NOT NULL,
    role_description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO roles (role_name, role_description) VALUES
('Administrator', 'Full system access and management'),
('Registrar', 'Enrollment and student records management'),
('Teacher', 'Grade encoding and class management'),
('Student', 'View grades and enrollment status'),
('Parent', 'Monitor student progress');

-- ============================================
-- USERS TABLE
-- ============================================
CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100),
    role_id INT NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    last_login DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(role_id),
    INDEX idx_role (role_id),
    INDEX idx_active (is_active)
);

-- Default admin account (password: admin123)
INSERT INTO users (username, password_hash, email, first_name, last_name, role_id) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@egradepro.com', 'System', 'Administrator', 1);

-- ============================================
-- SCHOOL YEARS TABLE
-- ============================================
CREATE TABLE school_years (
    sy_id INT PRIMARY KEY AUTO_INCREMENT,
    sy_name VARCHAR(50) NOT NULL UNIQUE,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_active TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_active (is_active)
);

INSERT INTO school_years (sy_name, start_date, end_date, is_active) VALUES
('2025-2026', '2025-06-01', '2026-03-31', 1);

-- ============================================
-- SECTIONS TABLE
-- ============================================
CREATE TABLE sections (
    section_id INT PRIMARY KEY AUTO_INCREMENT,
    section_name VARCHAR(50) NOT NULL,
    grade_level VARCHAR(20) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    adviser_id INT,
    capacity INT DEFAULT 45,
    current_enrollment INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (adviser_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_grade (grade_level),
    INDEX idx_active (is_active),
    UNIQUE KEY unique_section (section_name, academic_year)
);

-- ============================================
-- SUBJECTS TABLE
-- ============================================
CREATE TABLE subjects (
    subject_code VARCHAR(20) PRIMARY KEY,
    subject_name VARCHAR(100) NOT NULL,
    description TEXT,
    grade_level VARCHAR(20) NOT NULL,
    units INT DEFAULT 1,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_grade (grade_level),
    INDEX idx_active (is_active)
);

INSERT INTO subjects (subject_code, subject_name, description, grade_level) VALUES
('ENG101', 'English', 'English Language and Literature', 'Grade 7'),
('MATH101', 'Mathematics', 'Basic Mathematics', 'Grade 7'),
('SCI101', 'Science', 'Integrated Science', 'Grade 7'),
('FIL101', 'Filipino', 'Wikang Filipino', 'Grade 7'),
('AP101', 'Araling Panlipunan', 'Social Studies', 'Grade 7'),
('MAPEH101', 'MAPEH', 'Music, Arts, PE, and Health', 'Grade 7'),
('TLE101', 'TLE', 'Technology and Livelihood Education', 'Grade 7'),
('ESP101', 'Edukasyon sa Pagpapakatao', 'Values Education', 'Grade 7');

-- ============================================
-- STUDENTS TABLE
-- ============================================
CREATE TABLE students (
    student_id INT PRIMARY KEY AUTO_INCREMENT,
    lrn VARCHAR(12) UNIQUE NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100),
    birth_date DATE NOT NULL,
    gender ENUM('Male', 'Female') NOT NULL,
    contact_number VARCHAR(15),
    email VARCHAR(100),
    address TEXT,
    guardian_name VARCHAR(200),
    guardian_contact VARCHAR(15),
    grade_level VARCHAR(20) NOT NULL,
    section_id INT,
    school_year_id INT,
    enrollment_status ENUM('Enrolled', 'Pending', 'Transferred', 'Graduated') DEFAULT 'Pending',
    user_id INT,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (section_id) REFERENCES sections(section_id) ON DELETE SET NULL,
    FOREIGN KEY (school_year_id) REFERENCES school_years(sy_id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    UNIQUE KEY unique_lrn (lrn),
    INDEX idx_grade (grade_level),
    INDEX idx_status (enrollment_status),
    INDEX idx_section (section_id)
);

-- ============================================
-- TEACHER SUBJECT ASSIGNMENT TABLE
-- ============================================
CREATE TABLE teacher_subjects (
    ts_id INT PRIMARY KEY AUTO_INCREMENT,
    teacher_id INT NOT NULL,
    subject_code VARCHAR(20) NOT NULL,
    section_id INT NOT NULL,
    school_year_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (subject_code) REFERENCES subjects(subject_code) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(section_id) ON DELETE CASCADE,
    FOREIGN KEY (school_year_id) REFERENCES school_years(sy_id) ON DELETE CASCADE,
    UNIQUE KEY unique_teacher_subject (teacher_id, subject_code, section_id, school_year_id)
);

-- ============================================
-- GRADES TABLE
-- ============================================
CREATE TABLE grades (
    grade_id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    subject_code VARCHAR(20) NOT NULL,
    teacher_id INT NOT NULL,
    section_id INT NOT NULL,
    school_year_id INT NOT NULL,
    term VARCHAR(20) NOT NULL, -- '1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter'
    
    -- DepEd Components
    written_work DECIMAL(5,2) DEFAULT 0,
    performance_task DECIMAL(5,2) DEFAULT 0,
    quarterly_assessment DECIMAL(5,2) DEFAULT 0,
    initial_grade DECIMAL(5,2) DEFAULT 0,
    transmuted_grade DECIMAL(5,2) DEFAULT 0,
    
    final_grade DECIMAL(5,2) DEFAULT 0,
    remarks VARCHAR(50) DEFAULT 'Passed',
    
    encoded_by INT,
    encoded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (subject_code) REFERENCES subjects(subject_code) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(section_id) ON DELETE CASCADE,
    FOREIGN KEY (school_year_id) REFERENCES school_years(sy_id) ON DELETE CASCADE,
    FOREIGN KEY (encoded_by) REFERENCES users(user_id) ON DELETE SET NULL,
    
    UNIQUE KEY unique_grade (student_id, subject_code, section_id, school_year_id, term),
    INDEX idx_student (student_id),
    INDEX idx_subject (subject_code),
    INDEX idx_teacher (teacher_id),
    INDEX idx_section (section_id),
    INDEX idx_sy (school_year_id)
);

-- ============================================
-- ENROLLMENTS TABLE
-- ============================================
CREATE TABLE enrollments (
    enrollment_id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    school_year_id INT NOT NULL,
    grade_level VARCHAR(20) NOT NULL,
    section_id INT,
    enrollment_date DATE NOT NULL,
    enrollment_status ENUM('Pending', 'Approved', 'Rejected', 'Transferred', 'Graduated') DEFAULT 'Pending',
    processed_by INT,
    remarks TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (school_year_id) REFERENCES school_years(sy_id) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(section_id) ON DELETE SET NULL,
    FOREIGN KEY (processed_by) REFERENCES users(user_id) ON DELETE SET NULL,
    
    UNIQUE KEY unique_enrollment (student_id, school_year_id),
    INDEX idx_student (student_id),
    INDEX idx_sy (school_year_id),
    INDEX idx_status (enrollment_status)
);

-- ============================================
-- ATTENDANCE TABLE
-- ============================================
CREATE TABLE attendance (
    attendance_id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    subject_code VARCHAR(20) NOT NULL,
    section_id INT NOT NULL,
    date DATE NOT NULL,
    status ENUM('Present', 'Absent', 'Late', 'Excused') DEFAULT 'Present',
    remarks TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (subject_code) REFERENCES subjects(subject_code) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(section_id) ON DELETE CASCADE,
    
    INDEX idx_student (student_id),
    INDEX idx_subject (subject_code),
    INDEX idx_date (date)
);

-- ============================================
-- REPORTS TABLE
-- ============================================
CREATE TABLE reports (
    report_id INT PRIMARY KEY AUTO_INCREMENT,
    report_type VARCHAR(50) NOT NULL, -- 'SF1', 'SF5', 'SF9', 'GradeSummary', 'ReportCard'
    report_name VARCHAR(100) NOT NULL,
    school_year_id INT NOT NULL,
    generated_by INT NOT NULL,
    file_path VARCHAR(255),
    report_data JSON,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_active TINYINT(1) DEFAULT 1,
    
    FOREIGN KEY (school_year_id) REFERENCES school_years(sy_id) ON DELETE CASCADE,
    FOREIGN KEY (generated_by) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_type (report_type),
    INDEX idx_sy (school_year_id)
);

-- ============================================
-- ACTIVITY LOGS TABLE
-- ============================================
CREATE TABLE activity_logs (
    log_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    module VARCHAR(50) NOT NULL,
    description TEXT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_module (module),
    INDEX idx_created (created_at)
);

-- ============================================
-- NOTIFICATIONS TABLE
-- ============================================
CREATE TABLE notifications (
    notification_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type VARCHAR(50) DEFAULT 'info',
    link VARCHAR(255),
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_read (is_read)
);

-- ============================================
-- AI ANALYSIS TABLE
-- ============================================
CREATE TABLE ai_analysis (
    analysis_id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    school_year_id INT NOT NULL,
    term VARCHAR(20) NOT NULL,
    performance_score DECIMAL(5,2) DEFAULT 0,
    risk_level ENUM('Low', 'Medium', 'High') DEFAULT 'Low',
    analysis_data JSON,
    recommendations TEXT,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (school_year_id) REFERENCES school_years(sy_id) ON DELETE CASCADE,
    INDEX idx_student (student_id),
    INDEX idx_risk (risk_level)
);

-- ============================================
-- SYSTEM SETTINGS TABLE
-- ============================================
CREATE TABLE system_settings (
    setting_id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_group VARCHAR(50) DEFAULT 'general',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO system_settings (setting_key, setting_value, setting_group, description) VALUES
('school_name', 'Imelda Integrated Secondary School', 'general', 'School Name'),
('school_address', 'Imelda, Philippines', 'general', 'School Address'),
('school_contact', '123-456-7890', 'general', 'School Contact Number'),
('school_email', 'imelda.iss@deped.gov.ph', 'general', 'School Email'),
('grading_pass_mark', '75', 'grading', 'Passing Grade'),
('grading_ww_weight', '30', 'grading', 'Written Works Weight Percentage'),
('grading_pt_weight', '50', 'grading', 'Performance Tasks Weight Percentage'),
('grading_qa_weight', '20', 'grading', 'Quarterly Assessment Weight Percentage');

-- ============================================
-- INDEXES FOR PERFORMANCE
-- ============================================
CREATE INDEX idx_grades_final ON grades(final_grade);
CREATE INDEX idx_grades_remarks ON grades(remarks);
CREATE INDEX idx_enrollments_date ON enrollments(enrollment_date);
CREATE INDEX idx_students_grade ON students(grade_level);
CREATE INDEX idx_students_name ON students(last_name, first_name);

-- ============================================
-- VIEWS FOR COMMON QUERIES
-- ============================================

-- View: Active Enrollments
CREATE VIEW vw_active_enrollments AS
SELECT 
    e.enrollment_id,
    s.student_id,
    s.lrn,
    CONCAT(s.last_name, ', ', s.first_name) AS student_name,
    s.grade_level,
    sec.section_name,
    sy.sy_name,
    e.enrollment_status,
    e.enrollment_date
FROM enrollments e
JOIN students s ON e.student_id = s.student_id
LEFT JOIN sections sec ON e.section_id = sec.section_id
JOIN school_years sy ON e.school_year_id = sy.sy_id
WHERE e.enrollment_status = 'Approved' AND s.is_active = 1;

-- View: Student Grades Summary
CREATE VIEW vw_student_grades AS
SELECT 
    s.student_id,
    s.lrn,
    CONCAT(s.last_name, ', ', s.first_name) AS student_name,
    sub.subject_code,
    sub.subject_name,
    g.term,
    g.written_work,
    g.performance_task,
    g.quarterly_assessment,
    g.initial_grade,
    g.transmuted_grade,
    g.final_grade,
    g.remarks,
    sy.sy_name
FROM grades g
JOIN students s ON g.student_id = s.student_id
JOIN subjects sub ON g.subject_code = sub.subject_code
JOIN school_years sy ON g.school_year_id = sy.sy_id;