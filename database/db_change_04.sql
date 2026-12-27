-- For existing installations only; the current dump already includes these changes.
-- `php scripts/migrate.php` applies this file and skips whatever is already in place.

-- 1 = accept a single response from each signed-in or invited person.
-- Existing surveys keep the earlier behaviour (0 = people may respond again).
ALTER TABLE survey_set ADD COLUMN one_response TINYINT(1) NOT NULL DEFAULT 0;

-- 1 = respondents must answer the question.
ALTER TABLE questions ADD COLUMN is_required TINYINT(1) NOT NULL DEFAULT 0;

-- When the personal invitation was last emailed.
ALTER TABLE survey_link ADD COLUMN date_sent DATETIME NULL;

-- Recent sign-in and password-reset attempts, for rate limiting. Rows are removed after a day.
CREATE TABLE auth_attempts (
  id INT NOT NULL AUTO_INCREMENT,
  action VARCHAR(20) NOT NULL,
  identifier VARCHAR(200) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  date_created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY auth_attempts_ip (action, ip, date_created),
  KEY auth_attempts_date (date_created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Single-use password reset links. Only a hash of each token is stored.
CREATE TABLE password_resets (
  id INT NOT NULL AUTO_INCREMENT,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY password_resets_token (token_hash),
  KEY password_resets_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every survey page filters on these columns.
ALTER TABLE answers ADD INDEX answers_survey (survey_id, user_id);
ALTER TABLE answers ADD INDEX answers_question (question_id);
ALTER TABLE questions ADD INDEX questions_survey (survey_id);
ALTER TABLE section ADD INDEX section_survey (survey_id);
ALTER TABLE survey_link ADD INDEX survey_link_survey (survey_id, user_id);
ALTER TABLE public_survey_users ADD INDEX public_survey_users_email (survey_id, user_email);
