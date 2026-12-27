-- MySQL dump 10.13  Distrib 8.0.33, for Linux (x86_64)
--
-- Host: localhost    Database: survey_db
-- ------------------------------------------------------
-- Server version	8.0.33-0ubuntu0.23.04.2

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `answers`
--

DROP TABLE IF EXISTS survey_submissions;
CREATE TABLE survey_submissions (
  id BIGINT NOT NULL AUTO_INCREMENT,
  survey_id INT NOT NULL,
  user_id INT NOT NULL,
  public_survey_user_id INT NOT NULL DEFAULT 0,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY submissions_survey (survey_id, user_id, public_survey_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO survey_submissions (id,survey_id,user_id,public_survey_user_id,submitted_at) VALUES
(1,6,0,1,'2023-07-16 15:41:41'),(2,6,0,2,'2023-07-16 18:03:27');

DROP TABLE IF EXISTS `answers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `answers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `survey_id` int NOT NULL,
  `user_id` int NOT NULL,
  `public_survey_user_id` int DEFAULT '0',
  `answer` text NOT NULL,
  `question_id` int NOT NULL,
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `answers_survey` (`survey_id`,`user_id`),
  submission_id BIGINT NOT NULL,
  KEY answers_submission (survey_id, submission_id, id),
  KEY `answers_question` (`question_id`)
) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `answers`
--

LOCK TABLES `answers` WRITE;
/*!40000 ALTER TABLE `answers` DISABLE KEYS */;
INSERT INTO `answers` VALUES (13,6,0,1,'xEJBb',9,'2023-07-16 15:41:41',1),(14,6,0,1,'uHoDM',10,'2023-07-16 15:41:41',1),(15,6,0,1,'[3],[0],[1],[0],[1],[0],[5],[0],[8],[0]',11,'2023-07-16 15:41:41',1),(16,6,0,1,'hQGWS',5,'2023-07-16 15:41:41',1),(17,6,0,1,'[RXFzQ]',6,'2023-07-16 15:41:41',1),(18,6,0,1,'Can you help to double my salary?',7,'2023-07-16 15:41:41',1),(19,6,0,1,'TkawD',8,'2023-07-16 15:41:41',1),(20,6,0,1,'KTGhm',12,'2023-07-16 15:41:41',1),(21,6,0,1,'[3],[0],[4],[0],[7],[0],[0],[2]',13,'2023-07-16 15:41:41',1),(22,6,0,2,'yKdJZ',9,'2023-07-16 18:03:27',2),(23,6,0,2,'XQeES',10,'2023-07-16 18:03:27',2),(24,6,0,2,'[0],[4],[5],[0],[6],[0],[2],[0],[0],[4]',11,'2023-07-16 18:03:27',2),(25,6,0,2,'hQGWS',5,'2023-07-16 18:03:27',2),(26,6,0,2,'[wLDsB],[RGCta]',6,'2023-07-16 18:03:27',2),(27,6,0,2,'Nothing. Everything is perfect.',7,'2023-07-16 18:03:27',2),(28,6,0,2,'sGJST',8,'2023-07-16 18:03:27',2),(29,6,0,2,'hNeGf',12,'2023-07-16 18:03:27',2),(30,6,0,2,'[0],[2],[0],[4],[7],[0],[3],[0]',13,'2023-07-16 18:03:27',2);
/*!40000 ALTER TABLE `answers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `public_survey_users`
--

DROP TABLE IF EXISTS `public_survey_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `public_survey_users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `survey_id` int NOT NULL,
  `user_name` varchar(200) NOT NULL,
  `user_email` varchar(200) NOT NULL,
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_completed` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `public_survey_users_email` (`survey_id`,`user_email`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `public_survey_users`
--

LOCK TABLES `public_survey_users` WRITE;
/*!40000 ALTER TABLE `public_survey_users` DISABLE KEYS */;
INSERT INTO `public_survey_users` VALUES (1,6,'Public Respondent 1','respondent1@example.com','2023-07-16 15:34:01','2023-07-16 15:41:43'),(2,6,'Public Respondent 2','respondent2@example.com','2023-07-16 18:01:50','2023-07-16 18:03:29');
/*!40000 ALTER TABLE `public_survey_users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `questions`
--

DROP TABLE IF EXISTS `questions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `questions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `question` text NOT NULL,
  `frm_option` text NOT NULL,
  `type` varchar(50) NOT NULL,
  `order_by` int DEFAULT '0',
  `survey_id` int NOT NULL,
  `section_id` int NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `total_credits` smallint DEFAULT '100',
  `is_required` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `questions_survey` (`survey_id`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `questions`
--

LOCK TABLES `questions` WRITE;
/*!40000 ALTER TABLE `questions` DISABLE KEYS */;
INSERT INTO `questions` (id,question,frm_option,type,order_by,survey_id,section_id,date_created,total_credits) VALUES (1,'Sample Survey Question using Radio Button','{\"cKWLY\":\"Option 1\",\"esNuP\":\"Option 2\",\"dAWTD\":\"Option 3\",\"eZCpf\":\"Option 4\"}','radio_opt',3,1,1,'2022-11-10 12:04:46',100),
(2,'Question for Checkboxes','{\"qCMGO\":\"Checkbox label 1\",\"JNmhW\":\"Checkbox label 2\",\"zZpTE\":\"Checkbox label 3\",\"dOeJi\":\"Checkbox label 4\"}','check_opt',2,1,1,'2022-11-10 12:25:13',100),
(4,'Sample question for the text field','','textfield_s',1,1,1,'2022-11-10 13:34:21',100),
(5,'What\'s your gender?','{\"hQGWS\":\"Male\",\"XSUjx\":\"Female\",\"PUHXB\":\"Not sure\"}','radio_opt',0,6,2,'2022-09-24 13:56:20',100),
(6,'Do you like this organisation?','{\"wLDsB\":\"Like\",\"RGCta\":\"Unlike\",\"cndhR\":\"Hard to tell\",\"RXFzQ\":\"Do not want to tell you\"}','check_opt',0,6,2,'2022-09-24 13:56:58',100),
(7,'Can you give us some suggestions?','','textfield_s',0,6,2,'2022-09-24 13:57:13',100),
(8,'你在工作的时候是否更加愿意用华文交流？','{\"TkawD\":\"Yes, 我更加喜欢\",\"sGJST\":\"No, no preference\",\"CsWnE\":\"我自己也搞不清楚\"}','radio_opt',0,6,2,'2022-09-24 17:39:14',100),
(9,'How old are you?','{\"bvhxm\":\"20-30\",\"yKdJZ\":\"30-40\",\"xEJBb\":\"40+\"}','radio_opt',0,6,1,'2023-07-16 15:09:12',100),
(10,'Do you like to increase GST to 9% in year 2024?','{\"NFLpA\":\"Strongly Agree\",\"hrJPg\":\"Agree\",\"XQeES\":\"Neutral\",\"mffeR\":\"Disagree\",\"uHoDM\":\"Strongly Disagree\"}','likert_opt',0,6,1,'2023-07-16 15:09:59',100),
(11,'<b>If you are given more time, what will you do? </b>','{\"atLhN\":\"Read more books\",\"VgRkd\":\"Watch more TV\",\"eTjnL\":\"Chill out with friends\",\"fjOwI\":\"Sleep at home\",\"ugBVO\":\"Sleep outside\"}','quadratic_voting',0,6,1,'2023-07-16 15:11:24',100),
(12,'What is your expected salary range?','{\"HfeqP\":\"3000 - 5000\",\"GPQkt\":\"5000 - 7000\",\"KTGhm\":\"7000 - 9000\",\"xxRVA\":\"9000 - 11000\",\"hNeGf\":\"11000+\"}','likert_opt',0,6,2,'2023-07-16 15:15:16',100),
(13,'<b>Given you $10 in Singapore, what will do you?</b>','{\"cIzKn\":\"Buy 5 bottles of Coco-cola\",\"JzEiY\":\"Eat Big Mac from Mcdonald\",\"XnYGP\":\"Donate to those who need it more than me\",\"iDGTM\":\"Watch a movie alone\"}','quadratic_voting',0,6,2,'2023-07-16 15:19:56',81);
/*!40000 ALTER TABLE `questions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `section`
--

DROP TABLE IF EXISTS `section`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `section` (
  `id` int NOT NULL AUTO_INCREMENT,
  `survey_id` int NOT NULL,
  `section_title` varchar(200) NOT NULL DEFAULT '',
  `section_order` int NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_modified` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `section_description` varchar(900) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `section_survey` (`survey_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `section`
--

LOCK TABLES `section` WRITE;
/*!40000 ALTER TABLE `section` DISABLE KEYS */;
INSERT INTO `section` VALUES (1,6,'Personal Information',1,'2023-07-16 15:08:22','2023-07-16 15:20:34',''),(2,6,'<b><b><p style=\"color: red;\">Challenge Questions</p></b></b>',2,'2023-07-16 15:11:49','2023-07-16 15:20:54','');
/*!40000 ALTER TABLE `section` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `survey_link`
--

DROP TABLE IF EXISTS `survey_link`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `survey_link` (
  `id` int NOT NULL AUTO_INCREMENT,
  `survey_id` int NOT NULL,
  `user_id` int NOT NULL,
  `survey_uuid` varchar(50) NOT NULL,
  `is_expired` tinyint(1) NOT NULL DEFAULT '0',
  `expired_date` datetime NOT NULL DEFAULT ((now() + interval 100 day)),
  `is_retake_allowed` tinyint(1) NOT NULL DEFAULT '0',
  `link_status` enum('active','inactive','completed','expired') NOT NULL DEFAULT 'active',
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_completed` datetime DEFAULT NULL,
  `date_sent` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `survey_link_unique` (`survey_uuid`),
  KEY `survey_link_survey` (`survey_id`,`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `survey_link`
--

LOCK TABLES `survey_link` WRITE;
/*!40000 ALTER TABLE `survey_link` DISABLE KEYS */;
INSERT INTO `survey_link` (id,survey_id,user_id,survey_uuid,is_expired,expired_date,is_retake_allowed,link_status,date_created,date_completed) VALUES (3,6,0,'6774d26b-182e-546h-45d7-59e07890c374',0,'2023-10-24 00:08:40',0,'active','2023-07-16 00:08:40',NULL),(4,6,0,'52e62ecc-e462-494d-b2e4-8f4178699352',0,'2023-08-16 15:33:02',1,'active','2023-07-16 15:33:02',NULL);
/*!40000 ALTER TABLE `survey_link` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `survey_set`
--

DROP TABLE IF EXISTS `survey_set`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `survey_set` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `user_id` int NOT NULL,
  `start_date` datetime NOT NULL,
  `end_date` datetime NOT NULL,
  `status` enum('Draft','Active','Suspended','Ended','Archived') NOT NULL DEFAULT 'Draft',
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_modified` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `cover_id` tinyint unsigned DEFAULT NULL,
  `one_response` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `survey_set`
--

LOCK TABLES `survey_set` WRITE;
/*!40000 ALTER TABLE `survey_set` DISABLE KEYS */;
INSERT INTO `survey_set` (id,title,description,user_id,start_date,end_date,status,date_created,date_modified) VALUES (1,'Sample Survey','Sample Only',0,'2020-11-06 00:00:00','2022-12-10 00:00:00','Draft','2022-11-10 09:57:47','2023-07-16 00:08:39'),(2,'Survey 1','Sample2 Only. ',0,'2020-10-15 00:00:00','2022-12-30 00:00:00','Draft','2022-11-10 14:12:09','2023-07-16 00:08:39'),(3,'Survey 2','Sample3 Only. ',0,'2020-09-01 00:00:00','2022-11-27 00:00:00','Draft','2022-11-10 14:12:33','2023-07-16 00:08:39'),(4,'Survey 23','Sample4 Only. ',0,'2020-09-10 00:00:00','2022-11-27 00:00:00','Draft','2022-11-10 14:14:03','2023-07-16 00:08:39'),(5,'Sample Survey 101','Sample only',0,'2020-10-01 00:00:00','2022-11-23 00:00:00','Draft','2022-11-10 14:14:29','2023-07-16 00:08:39'),(6,'Sample Quadratic Survey','Sample quadratic voting survey',1,'2023-07-16 23:23:00','2023-07-18 00:00:00','Ended','2022-09-24 13:05:28','2023-07-18 02:17:46');
/*!40000 ALTER TABLE `survey_set` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `firstname` varchar(200) NOT NULL,
  `lastname` varchar(200) NOT NULL,
  `middlename` varchar(200) NOT NULL,
  `contact` varchar(100) NOT NULL,
  `address` text NOT NULL,
  `email` varchar(200) NOT NULL,
  UNIQUE KEY users_email_unique (email),
  `password` text NOT NULL,
  `type` tinyint(1) NOT NULL DEFAULT '3' COMMENT '1=Admin,2 = Staff, 3= Subscriber',
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `auth_attempts`
--

DROP TABLE IF EXISTS `auth_attempts`;
CREATE TABLE `auth_attempts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action` varchar(20) NOT NULL,
  `identifier` varchar(200) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `date_created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `auth_attempts_ip` (`action`,`ip`,`date_created`),
  KEY `auth_attempts_date` (`date_created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `password_resets_token` (`token_hash`),
  KEY `password_resets_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2023-07-24 12:49:11



--
-- Application database user: create a least-privilege account yourself, e.g.
--   CREATE USER 'survey'@'localhost' IDENTIFIED BY '<strong password>';
--   GRANT SELECT, INSERT, UPDATE, DELETE ON survey_db.* TO 'survey'@'localhost';
-- Never grant ALL PRIVILEGES or allow '%' (any host) for the application account.
--

DROP TABLE IF EXISTS admin_audit;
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
