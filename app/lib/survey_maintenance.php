<?php

/**
 * Mark every Active or Suspended survey whose end date has passed as Ended, so it can be
 * archived, or reopened with a later closing date.
 */
function update_all_survey_status(): void
{
  global $conn;
  $now = date('Y-m-d H:i:s');
  $stmt = $conn->prepare("UPDATE survey_set SET status = 'Ended' WHERE status IN ('Active', 'Suspended') AND end_date < ?");
  $stmt->bind_param('s', $now);
  $stmt->execute();
}

/**
 * Backward compatibility: move questions without a matching section in their own survey into their survey's
 * first section, creating "Section 1" when the survey has none.
 */
function migrate_all_questions_to_sections(mysqli $conn): void
{
  // Some legacy records reference a section belonging to another survey.
  $surveys = $conn->query('SELECT DISTINCT q.survey_id FROM questions q
      JOIN survey_set survey ON survey.id=q.survey_id
      LEFT JOIN section s ON s.id=q.section_id AND s.survey_id=q.survey_id WHERE s.id IS NULL');
  while ($row = $surveys->fetch_assoc()) {
    $survey_id = (int)$row['survey_id'];
    $section = $conn->query("SELECT id FROM section WHERE survey_id = $survey_id ORDER BY section_order, id LIMIT 1")->fetch_assoc();
    if ($section) {
      $section_id = (int)$section['id'];
    } else {
      $conn->query("INSERT INTO section (survey_id, section_title, section_description, section_order) VALUES ($survey_id, 'Section 1', '', 0)");
      $section_id = (int)$conn->insert_id;
    }
    if ($section_id > 0) {
      $conn->query("UPDATE questions q LEFT JOIN section s ON s.id=q.section_id AND s.survey_id=q.survey_id
                    SET q.section_id=$section_id WHERE q.survey_id=$survey_id AND s.id IS NULL");
    }
  }
}
