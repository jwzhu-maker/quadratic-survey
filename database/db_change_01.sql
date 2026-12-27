
/* Change by William on 19 Oct to add total_credits to Quadratic Voting Questions */

use survey_db;

ALTER TABLE  `questions` ADD COLUMN `total_credits` smallint default 100;

ALTER TABLE  `answers` ADD COLUMN  `public_survey_user_id` int DEFAULT 0;

ALTER TABLE `survey_set` ADD COLUMN `date_modified` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp();


