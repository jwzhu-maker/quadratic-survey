
/* Change by William on 28 Oct to support survey section and archive */

use survey_db;

# CREATE A TABLE `SECTION` TO STORE THE SECTION DETAILS
DROP TABLE IF EXISTS `section`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `section` (
   `id` int NOT NULL AUTO_INCREMENT,
   `survey_id` int NOT NULL,
   `section_title` varchar(200) NOT NULL DEFAULT '',
   `section_description` varchar(900) NOT NULL DEFAULT '',
   `section_order` int NOT NULL DEFAULT 0,
   `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
   `date_modified` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
   PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;


ALTER TABLE questions ADD COLUMN `section_id` int NOT NULL DEFAULT '0';

ALTER TABLE questions MODIFY COLUMN `order_by` int DEFAULT 0;
update questions set order_by = 0 where order_by is null;

ALTER TABLE survey_set MODIFY COLUMN `status` enum('Draft','Active','Suspended','Ended','Archived') NOT NULL DEFAULT 'Draft';

ALTER TABLE section MODIFY COLUMN `section_title` varchar(200) NOT NULL DEFAULT '';
ALTER TABLE section DROP COLUMN `section_description`;
ALTER TABLE section ADD COLUMN `section_description` varchar(900) NOT NULL DEFAULT '';

/* clean up the DB due to previous changes */
delete from answers where public_survey_user_id = 0;
