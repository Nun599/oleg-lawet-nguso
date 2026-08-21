-- ============================================================
-- EGRADEPRO — Migration: Assessment Items (Auto-Computation)
-- Run this once against your existing `egradepro` database.
-- Adds the ability to encode individual quizzes / performance
-- tasks / exams / attendance / recitation, etc. per category
-- (Written Work, Performance Task, Quarterly Assessment) so the
-- % per category is auto-computed instead of typed in manually —
-- the same way a teacher would do it in Excel:
--     % Score = (Total Raw Score / Total Highest Possible Score) x 100
-- ============================================================

USE egradepro;

CREATE TABLE IF NOT EXISTS assessment_items (
    item_id INT PRIMARY KEY AUTO_INCREMENT,
    teacher_id INT NOT NULL,
    subject_code VARCHAR(20) NOT NULL,
    section_id INT NOT NULL,
    school_year_id INT NOT NULL,
    term VARCHAR(20) NOT NULL,          -- '1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter'
    category ENUM('WW', 'PT', 'QA') NOT NULL,  -- Written Work / Performance Task / Quarterly Assessment
    item_name VARCHAR(100) NOT NULL,    -- e.g. 'Quiz 1', 'Seatwork', 'Attendance', 'Recitation', 'Long Exam'
    highest_score DECIMAL(6,2) NOT NULL DEFAULT 100,
    item_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (teacher_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (subject_code) REFERENCES subjects(subject_code) ON DELETE CASCADE,
    FOREIGN KEY (section_id) REFERENCES sections(section_id) ON DELETE CASCADE,
    FOREIGN KEY (school_year_id) REFERENCES school_years(sy_id) ON DELETE CASCADE,

    INDEX idx_lookup (teacher_id, subject_code, section_id, school_year_id, term, category),
    INDEX idx_active (is_active)
);

CREATE TABLE IF NOT EXISTS assessment_scores (
    score_id INT PRIMARY KEY AUTO_INCREMENT,
    item_id INT NOT NULL,
    student_id INT NOT NULL,
    raw_score DECIMAL(6,2) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (item_id) REFERENCES assessment_items(item_id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,

    UNIQUE KEY unique_score (item_id, student_id),
    INDEX idx_student (student_id)
);
