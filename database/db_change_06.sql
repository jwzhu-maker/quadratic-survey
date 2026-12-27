-- Existing surveys retain their participation and reporting policies.
ALTER TABLE survey_set ADD COLUMN audience ENUM('public','members','invite') NOT NULL DEFAULT 'public';
ALTER TABLE survey_set ADD COLUMN verify_email TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE survey_set ADD COLUMN private_results TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE survey_submissions ADD COLUMN verified_key BINARY(32) NULL;
ALTER TABLE survey_submissions ADD UNIQUE KEY verified_once (survey_id, verified_key);
CREATE TABLE admin_audit (
  id BIGINT NOT NULL AUTO_INCREMENT,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actor_id INT NOT NULL,
  event VARCHAR(64) NOT NULL,
  survey_id INT NULL,
  subject_id INT NULL,
  PRIMARY KEY (id),
  KEY audit_survey (survey_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
