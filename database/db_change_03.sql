-- For existing installations only. A null cover uses the survey's automatic design.
ALTER TABLE survey_set ADD COLUMN cover_id TINYINT UNSIGNED NULL;
