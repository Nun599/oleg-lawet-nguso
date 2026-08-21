-- ============================================================
-- ONLINE STUDENT ENROLLMENT MODULE
-- Run this once:  mysql -u root egradepro < database/migration_online_enrollment.sql
-- ============================================================
USE egradepro;

-- Online enrollment applications (submitted by students/parents, no login needed)
CREATE TABLE IF NOT EXISTS online_applications (
    application_id INT PRIMARY KEY AUTO_INCREMENT,
    reference_no VARCHAR(20) UNIQUE NOT NULL,

    -- Application type
    application_type ENUM('New Student','Transferee','Returning','Continuing') DEFAULT 'New Student',
    grade_level VARCHAR(20) NOT NULL,
    strand VARCHAR(20) DEFAULT NULL,          -- Grade 11 / 12 only (GAS, HUMSS)
    school_year_id INT DEFAULT NULL,

    -- Learner information
    lrn VARCHAR(12) DEFAULT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) DEFAULT NULL,
    suffix VARCHAR(10) DEFAULT NULL,
    birth_date DATE NOT NULL,
    birth_place VARCHAR(200) DEFAULT NULL,
    gender ENUM('Male','Female') NOT NULL,
    religion VARCHAR(100) DEFAULT NULL,
    nationality VARCHAR(100) DEFAULT 'Filipino',
    contact_number VARCHAR(15) DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    address TEXT,

    -- Guardian / parents
    father_name VARCHAR(200) DEFAULT NULL,
    mother_name VARCHAR(200) DEFAULT NULL,
    guardian_name VARCHAR(200) DEFAULT NULL,
    guardian_relationship VARCHAR(50) DEFAULT NULL,
    guardian_contact VARCHAR(15) DEFAULT NULL,

    -- Previous school
    last_school_name VARCHAR(200) DEFAULT NULL,
    last_school_address VARCHAR(255) DEFAULT NULL,
    last_school_year VARCHAR(20) DEFAULT NULL,
    last_grade_completed VARCHAR(20) DEFAULT NULL,

    -- Report card grades (used for automatic section assignment)
    english_grade DECIMAL(5,2) DEFAULT 0,
    math_grade DECIMAL(5,2) DEFAULT 0,
    science_grade DECIMAL(5,2) DEFAULT 0,
    filipino_grade DECIMAL(5,2) DEFAULT 0,
    ap_grade DECIMAL(5,2) DEFAULT 0,
    tle_grade DECIMAL(5,2) DEFAULT 0,
    mapeh_grade DECIMAL(5,2) DEFAULT 0,
    average_grade DECIMAL(5,2) DEFAULT 0,

    -- Processing
    status ENUM('Pending','Under Review','Approved','Rejected') DEFAULT 'Pending',
    remarks TEXT,
    reviewed_by INT DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    student_id INT DEFAULT NULL,
    enrollment_id INT DEFAULT NULL,
    submitted_ip VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_status (status),
    INDEX idx_grade (grade_level),
    INDEX idx_ref (reference_no)
);

-- Uploaded documents for each application
CREATE TABLE IF NOT EXISTS application_documents (
    document_id INT PRIMARY KEY AUTO_INCREMENT,
    application_id INT NOT NULL,
    doc_key VARCHAR(50) NOT NULL,          -- e.g. form138, psa, good_moral
    doc_label VARCHAR(150) NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    file_type VARCHAR(100) DEFAULT NULL,
    file_size INT DEFAULT 0,
    is_verified TINYINT(1) DEFAULT 0,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (application_id) REFERENCES online_applications(application_id) ON DELETE CASCADE,
    INDEX idx_app (application_id)
);

-- Used by walk-in enrollment (created here if it does not exist yet)
CREATE TABLE IF NOT EXISTS enrollment_requirements (
    requirement_id INT PRIMARY KEY AUTO_INCREMENT,
    enrollment_id INT NOT NULL,
    form_138 TINYINT(1) DEFAULT 0,
    form_137 TINYINT(1) DEFAULT 0,
    psa_birth_cert TINYINT(1) DEFAULT 0,
    good_moral TINYINT(1) DEFAULT 0,
    id_picture TINYINT(1) DEFAULT 0,
    submitted_at DATETIME DEFAULT NULL,
    INDEX idx_enrollment (enrollment_id)
);
