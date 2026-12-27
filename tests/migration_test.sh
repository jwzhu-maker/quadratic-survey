#!/usr/bin/env bash
# Run after docker compose up --build. Use a separate MySQL container with no published ports or persistent data.
set -euo pipefail
cd "$(dirname "$0")/.."
image=$(docker compose images -q web | head -1)
test -n "$image"
export MYSQL_PASSWORD
MYSQL_PASSWORD=$(openssl rand -hex 24)
db=$(docker run -d --rm --network none -e MYSQL_RANDOM_ROOT_PASSWORD=yes -e MYSQL_DATABASE=survey_db \
  -e MYSQL_USER=survey -e MYSQL_PASSWORD mysql:8.0)
trap 'docker stop "$db" >/dev/null' EXIT
sql() {
  docker exec -i "$db" sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -h127.0.0.1 -usurvey survey_db -N'
}
migrate() {
  DB_PASSWORD="$MYSQL_PASSWORD" docker run --rm --network "container:$db" -v "$PWD:/var/www/html:ro" \
    -e DB_PASSWORD -e DB_HOST=127.0.0.1 "$image" php scripts/migrate.php
}
for i in {1..60}; do
  if sql <<< 'SELECT 1' >/dev/null 2>&1; then break; fi
  sleep 1
done
sql < database/survey_db_dump_20230724.sql
# Simulate the previous schema, with a second response by the same person.
sql <<'SQL'
DROP TABLE admin_audit;
ALTER TABLE survey_set DROP audience, DROP verify_email, DROP private_results;
ALTER TABLE users DROP INDEX users_email_unique;
ALTER TABLE answers DROP INDEX answers_submission, DROP COLUMN submission_id;
DROP TABLE survey_submissions;
-- An open survey whose links carry the old, never enforced expiry date.
UPDATE survey_set SET status='Active', end_date='2099-01-01' WHERE id=6;
UPDATE survey_link SET link_status='inactive' WHERE id=4;
INSERT INTO answers (survey_id,user_id,public_survey_user_id,answer,question_id)
  SELECT survey_id,user_id,public_survey_user_id,answer,question_id FROM answers WHERE id=13;
INSERT INTO users (firstname,lastname,middlename,contact,address,email,password)
  VALUES ('A','One','','','','a@example.com','unused'),('B','Two','','','','A@example.com','unused');
SQL
if migrate; then echo 'Duplicate email preflight failed'; exit 1; fi
test "$(sql <<< 'SELECT COUNT(*) FROM users')" = 2
sql <<< "DELETE FROM users WHERE firstname='B'"
migrate
check_rows() {
  sql <<< "SELECT GROUP_CONCAT(CONCAT(id,'=',submission_id) ORDER BY id) FROM answers"
}
before=$(check_rows)
# Links issued before expiry was enforced must keep working until their survey closes.
test "$(sql <<< "SELECT expired_date='2099-01-01' FROM survey_link WHERE id=3")" = 1
test "$(sql <<< "SELECT expired_date<now() FROM survey_link WHERE id=4")" = 1
sql <<< "UPDATE survey_link SET expired_date='2098-01-01' WHERE id=3"
test "$(sql <<< "SELECT COUNT(*) FROM survey_set WHERE audience!='public' OR verify_email OR private_results")" = 0
sql <<< "UPDATE survey_set SET audience='invite', verify_email=1, private_results=1 WHERE id=1"
test "$(sql <<< 'SELECT COUNT(*) FROM survey_submissions')" = 3
test "$(sql <<< 'SELECT COUNT(*) FROM answers a JOIN survey_submissions s ON s.id=a.submission_id AND s.survey_id=a.survey_id AND s.public_survey_user_id=a.public_survey_user_id')" = 19
migrate
test "$(sql <<< "SELECT COUNT(*) FROM survey_set WHERE id=1 AND audience='invite' AND verify_email AND private_results")" = 1
test "$before" = "$(check_rows)"
test "$(sql <<< "SELECT expired_date='2098-01-01' FROM survey_link WHERE id=3")" = 1
test "$(sql <<< 'SELECT COUNT(*) FROM survey_submissions')" = 3
sql <<'SQL'
INSERT INTO public_survey_users (survey_id,user_name,user_email,date_created) VALUES
 (6,'Abandoned','abandoned@example.com',NOW() - INTERVAL 31 DAY),(6,'Recent','recent@example.com',NOW());
UPDATE public_survey_users SET date_completed=NULL WHERE id=1;
SQL
DB_PASSWORD="$MYSQL_PASSWORD" docker run --rm --network "container:$db" -v "$PWD:/var/www/html:ro" \
  -e DB_PASSWORD -e DB_HOST=127.0.0.1 "$image" php scripts/prune_registrations.php
test "$(sql <<< "SELECT COUNT(*) FROM public_survey_users WHERE user_name='Abandoned'")" = 0
test "$(sql <<< "SELECT COUNT(*) FROM public_survey_users WHERE id IN (1,2) OR user_name='Recent'")" = 3
echo 'ok - links from before expiry was enforced'
echo 'ok - abandoned registration retention'
echo 'ok - duplicate email preflight, historical responses and repeat migration'
