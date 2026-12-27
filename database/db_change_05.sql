-- Use scripts/migrate.php with application writes stopped to backfill old responses.
ALTER TABLE users ADD UNIQUE KEY users_email_unique (email);
CREATE TABLE survey_submissions (
  id BIGINT NOT NULL AUTO_INCREMENT,
  survey_id INT NOT NULL,
  user_id INT NOT NULL,
  public_survey_user_id INT NOT NULL DEFAULT 0,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY submissions_survey (survey_id, user_id, public_survey_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE answers ADD COLUMN submission_id BIGINT NULL;
ALTER TABLE answers ADD INDEX answers_submission (survey_id, submission_id, id);
