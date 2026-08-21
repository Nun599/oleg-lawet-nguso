-- Run this once in phpMyAdmin (select the egradepro database first)
-- Stores AI Assistant chatbot tips per student so they can be shown
-- in the Student Portal's Recommendations card.

CREATE TABLE IF NOT EXISTS `ai_chat_recommendations` (
  `recommendation_id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `teacher_id` INT(11) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`recommendation_id`),
  KEY `idx_student_id` (`student_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
