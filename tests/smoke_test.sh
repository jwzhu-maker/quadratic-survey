#!/usr/bin/env bash
# End-to-end smoke test against a running stack (docker compose up -d).
#   ./tests/smoke_test.sh
# Reads the admin login and DB password from .env (see scripts/init-env.sh). Creates test data in the database.
set -u
cd "$(dirname "$0")/.."
if [ -f .env ]; then set -a; . ./.env; set +a; fi
BASE="${BASE_URL:-http://localhost:8080}"
: "${ADMIN_EMAIL:?Set ADMIN_EMAIL (run ./scripts/init-env.sh)}"
: "${ADMIN_PASSWORD:?Set ADMIN_PASSWORD (run ./scripts/init-env.sh)}"
: "${DB_PASSWORD:?Set DB_PASSWORD (run ./scripts/init-env.sh)}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
PASS=0; FAIL=0

check() { # name expected actual
  if [ "$2" == "$3" ]; then PASS=$((PASS+1)); echo "  ok   - $1";
  else FAIL=$((FAIL+1)); echo "  FAIL - $1 (expected '$2', got '$3')"; fi
}
csrf() { # cookiejar page -> prints token
  curl -s -b "$1" -c "$1" "$BASE/$2" | sed -n 's/.*name="csrf-token" content="\([a-f0-9]*\)".*/\1/p' | head -1
}
post() { # cookiejar token action data... -> body
  local jar=$1 tok=$2 act=$3; shift 3
  curl -s -b "$jar" -c "$jar" -H "X-CSRF-Token: $tok" -H 'X-Requested-With: XMLHttpRequest' -X POST "$BASE/ajax.php?action=$act" "$@"
}
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
# SQL runner: Docker by default; set LOCAL_MYSQL=1 for a local MySQL (e.g. in a cloud environment).
sql() {
  if [ -n "${LOCAL_MYSQL:-}" ]; then mysql -usurvey -p"$DB_PASSWORD" survey_db -N -e "$1" 2>/dev/null;
  else docker compose exec -T db mysql -usurvey -p"$DB_PASSWORD" survey_db -N -e "$1" 2>/dev/null; fi
}

# Start clean, so the test can be run again on the same database.
sql "delete from users where email in ('sub@example.com','sub.new@example.com')"
sql "delete from auth_attempts"

echo "# Anonymous access is blocked"
A="$TMP/anon"; TA=$(csrf "$A" login.php)
check "anon save_user rejected"        "403" "$(code -b "$A" -H "X-CSRF-Token: $TA" -X POST "$BASE/ajax.php?action=save_user" -d 'firstname=x&lastname=y&email=evil@x.com&password=pw123456&type=1')"
check "anon delete_survey rejected"    "403" "$(code -b "$A" -H "X-CSRF-Token: $TA" -X POST "$BASE/ajax.php?action=delete_survey" -d 'id=1')"
check "missing CSRF token rejected"    "403" "$(code -b "$A" -X POST "$BASE/ajax.php?action=login" -d "email=$ADMIN_EMAIL&password=$ADMIN_PASSWORD")"
check "unknown action rejected"        "404" "$(code "$BASE/ajax.php?action=__destruct")"
check "anon CSV download redirected"   "302" "$(code "$BASE/survey_export.php?id=6")"
check "anon report page redirected"    "302" "$(code "$BASE/index.php?page=survey_results&id=6")"
check "anon modal page redirected"     "302" "$(code "$BASE/modal.php?name=question&sid=1")"
check "test files not served"         "blocked" "$(c=$(code "$BASE/tests/smoke_test.sh"); [ "$c" = 404 ] || [ "$c" = 403 ] && echo blocked || echo "$c")"
check ".git not served"               "blocked" "$(c=$(code "$BASE/.git/config"); [ "$c" = 404 ] || [ "$c" = 403 ] && echo blocked || echo "$c")"
check "SQL dump not served"           "blocked" "$(c=$(code "$BASE/database/survey_db_dump_20230724.sql"); [ "$c" = 404 ] || [ "$c" = 403 ] && echo blocked || echo "$c")"
check ".env not served"               "blocked" "$(c=$(code "$BASE/.env"); [ "$c" = 404 ] || [ "$c" = 403 ] && echo blocked || echo "$c")"
check "admin script not web-callable" "blocked" "$(c=$(code "$BASE/scripts/create_admin.php"); [ "$c" = 404 ] || [ "$c" = 403 ] && echo blocked || echo "$c")"
check "app code not web-callable" "blocked" "$(c=$(code "$BASE/app/lib/config.php"); [ "$c" = 404 ] || [ "$c" = 403 ] && echo blocked || echo "$c")"
check "app pages not web-callable" "blocked" "$(c=$(code "$BASE/app/pages/users.php"); [ "$c" = 404 ] || [ "$c" = 403 ] && echo blocked || echo "$c")"
check "unknown modal rejected"         "404" "$(code "$BASE/modal.php?name=../index")"
check "renamed page redirects"         "308" "$(code "$BASE/surveystart.php?surveyuuid=x")"
check "redirect keeps the query" "yes" "$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/surveyend.php?receipt=abc" | grep -q 'survey_confirmation.php?receipt=abc$' && echo yes || echo no)"
check "scripts limited to our own files" "yes" "$(curl -sI "$BASE/login.php" | grep -i '^content-security-policy:' | grep -q "script-src 'self';" && echo yes || echo no)"
check "no inline scripts" "0" "$(curl -s "$BASE/login.php" | grep -cE '<script>|onclick=')"
check "migration script not web-callable" "404" "$(code "$BASE/scripts/migrate.php")"
check "phpinfo page removed"           "404" "$(code "$BASE/william_info.php")"
check "bad survey uuid rejected"       "404" "$(code "$BASE/survey.php?surveyuuid=x%27%20or%201=1--")"
check "malformed link presents a 404"    "404" "$(code "$BASE/survey.php?surveyuuid%5B%5D=x")"
check "invalid link shows guidance"     "yes" "$(curl -s "$BASE/survey.php?surveyuuid=invalid" | grep -q 'Survey link unavailable' && echo yes || echo no)"
check "no receipt without submission"   "404" "$(code "$BASE/survey_confirmation.php")"

echo "# Login"
J="$TMP/admin"; T=$(csrf "$J" login.php)
check "no default admin@admin.com login" "3" "$(post "$J" "$T" login -d "email=admin@admin.com&password=admin123")"
check "wrong password rejected"        "3" "$(post "$J" "$T" login -d "email=$ADMIN_EMAIL&password=wrong")"
check "SQLi in email rejected"         "3" "$(post "$J" "$T" login -d "email=$ADMIN_EMAIL'--&password=x")"
check "admin login"                    "1" "$(post "$J" "$T" login -d "email=$ADMIN_EMAIL&password=$ADMIN_PASSWORD")"
T=$(csrf "$J" index.php)
X="$TMP/guess"; TX=$(csrf "$X" login.php)
check "repeated guesses are blocked" "3 3 3 3 3 4 4" "$(for i in 1 2 3 4 5 6; do printf '%s ' "$(post "$X" "$TX" login -d "email=$ADMIN_EMAIL&password=guess$i")"; done; post "$X" "$TX" login -d "email=$ADMIN_EMAIL&password=$ADMIN_PASSWORD")"
check "other accounts are not blocked" "3" "$(post "$X" "$TX" login -d "email=someone.else@example.com&password=x")"
check "block ends after 15 minutes" "1" "$(sql "update auth_attempts set date_created=date_created-interval 16 minute"; post "$X" "$TX" login -d "email=$ADMIN_EMAIL&password=$ADMIN_PASSWORD")"
check "password reset needs email settings" "0" "$(X="$TMP/reset"; TX=$(csrf "$X" login.php); post "$X" "$TX" request_password_reset -d "email=$ADMIN_EMAIL")"
check "made-up reset token rejected" "3" "$(X="$TMP/reset"; TX=$(csrf "$X" login.php); post "$X" "$TX" reset_password -d "token=abc&password=newpassword1&cpass=newpassword1")"
check "LFI page param falls back home" "200" "$(code -b "$J" "$BASE/index.php?page=../../../../etc/passwd")"
check "old CSRF token invalid after login" "403" "$(code -b "$J" -H "X-CSRF-Token: $TA" -X POST "$BASE/ajax.php?action=save_survey" -d 'title=x')"

echo "# Workspace"
check "old page name redirects"       "301" "$(code -b "$J" "$BASE/index.php?page=view_survey_report&id=6")"
check "redirect keeps other params" "yes" "$(curl -s -o /dev/null -b "$J" -w '%{redirect_url}' "$BASE/index.php?page=view_survey_report&id=6" | grep -q 'page=survey_results&id=6$' && echo yes || echo no)"
DASHBOARD=$(curl -s -b "$J" "$BASE/index.php?page=overview")
check "overview renders survey gallery" "yes" "$(grep -q 'id="gallery"' <<<"$DASHBOARD" && echo yes || echo no)"
check "questions belong to their survey sections" "0" "$(sql "select count(*) from questions q join survey_set v on v.id=q.survey_id left join section s on q.section_id=s.id and q.survey_id=s.survey_id where s.id is null")"

echo "# Survey authoring"
START=$(date -v-1H '+%Y-%m-%dT%H:%M' 2>/dev/null || date -d '-1 hour' '+%Y-%m-%dT%H:%M')
END=$(date -v+7d '+%Y-%m-%dT%H:%M' 2>/dev/null || date -d '+7 days' '+%Y-%m-%dT%H:%M')
COVER=""
if [ "$(sql "select count(*) from information_schema.columns where table_schema=database() and table_name='survey_set' and column_name='cover_id'")" = 1 ]; then
  COVER="&cover_id=5"
fi
SID=$(post "$J" "$T" save_survey -d "audience=public&private_results=0&title=Smoke+O'Brien+\"test\"&description=<p>desc</p>&start_date=$START&end_date=$END$COVER")
check "create survey returns id"       "yes" "$([ "${SID:-0}" -gt 0 ] 2>/dev/null && echo yes || echo "no:$SID")"
SEC=$(post "$J" "$T" get_new_section_id -d "survey_id=$SID")
check "create section"                 "yes" "$([ "${SEC:-0}" -gt 0 ] 2>/dev/null && echo yes || echo no)"
check "radio question"    "1" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=radio_opt&question=Pick+one&label[]=Red&label[]=It's+blue")"
check "checkbox question" "1" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=check_opt&question=Pick+many&label[]=A&label[]=B&label[]=C")"
check "text question"     "1" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=textfield_s&question=Comments")"
check "quadratic question" "1" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=quadratic_voting&question=Vote&total_credits=25&options[]=X&options[]=Y")"
check "option starting with <" "1" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=radio_opt&question=Age&is_required=1" --data-urlencode 'label[]=<18' --data-urlencode 'label[]=18 & over')"
check "invalid question type rejected" "0" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=evil&question=Q")"
IDS=$(sql "select id from questions where survey_id=$SID order by id desc" | sed 's/^/qid[]=/' | paste -sd '&' -)
check "reorder draft questions" "1" "$(post "$J" "$T" action_update_qsort -d "$IDS")"
check "reject incomplete question order" "0" "$(post "$J" "$T" action_update_qsort -d "${IDS%%&*}")"
check "append after sorting" "1" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=textfield_s&question=Last")"
LAST=$(sql "select id from questions where survey_id=$SID and question='Last'")
check "new question placed last" "$LAST" "$(sql "select id from questions where survey_id=$SID order by abs(order_by) desc, id desc limit 1")"
check "delete last draft question" "1" "$(post "$J" "$T" delete_question -d "id=$LAST")"
check "view survey page renders"       "200" "$(code -b "$J" "$BASE/index.php?page=survey_builder&id=$SID")"
check "preview page renders"           "200" "$(code -b "$J" "$BASE/index.php?page=survey_preview&id=$SID")"
PREVIEW=$(curl -s -b "$J" "$BASE/index.php?page=survey_preview&id=$SID")
check "preview has the voting budget" "yes" "$(grep -q 'data-budget="25"' <<<"$PREVIEW" && echo yes || echo no)"
check "option <18 is shown" "yes" "$(grep -q '<span>&lt;18</span>' <<<"$PREVIEW" && echo yes || echo no)"
check "required question is marked" "1" "$(grep -c 'data-required="1"' <<<"$PREVIEW")"
check "preserve simple description formatting" "yes" "$(grep -q '<p>desc</p>' <<<"$PREVIEW" && echo yes || echo no)"
check "preview has no submit action" "yes" "$(grep -q 'Submit response' <<<"$PREVIEW" && echo no || echo yes)"
if [ -n "$COVER" ]; then
  check "preview uses selected cover" "yes" "$(grep -q 'class="cover art-5"' <<<"$PREVIEW" && echo yes || echo no)"
fi
printf '\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\x00\x00\x00\x00IEND\xaeB`\x82' > "$TMP/pixel.png"
IMG=$(post "$J" "$T" save_page_img -F "img=@$TMP/pixel.png;type=image/png" | sed -n 's#.*"link":"[^"]*\\/assets\\/uploads\\/\([a-f0-9]*\.png\)".*#\1#p')
check "uploaded image is served"        "200" "$(code "$BASE/assets/uploads/${IMG:-missing}")"
check "activate survey"                "1" "$(post "$J" "$T" activate_survey -d "id=$SID")"
check "questions locked once active"   "0" "$(post "$J" "$T" save_question -d "sid=$SID&section_id=$SEC&type=textfield_s&question=Late")"
check "active question order locked" "0" "$(post "$J" "$T" action_update_qsort -d "$IDS")"
UUID=$(post "$J" "$T" generate_public_survey_link -d "id=$SID")
check "public link generated"          "yes" "$(echo "$UUID" | grep -Eq '^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$' && echo yes || echo "no:$UUID")"

check "sharing again returns the same link" "$UUID" "$(post "$J" "$T" generate_public_survey_link -d "id=$SID")"
OLD=$UUID; UUID=$(post "$J" "$T" replace_public_survey_link -d "id=$SID")
check "replaced link differs" "yes" "$([ -n "$UUID" ] && [ "$UUID" != 0 ] && [ "$UUID" != "$OLD" ] && echo yes || echo no)"
check "old link is switched off" "yes" "$(curl -s "$BASE/survey.php?surveyuuid=$OLD" | grep -q 'This link is inactive' && echo yes || echo no)"
check "invitations need email settings" "0" "$(post "$J" "$T" send_invitations -d "id=$SID&users[]=1")"

echo "# Public respondent"
sql "select q.id, q.type, q.frm_option from questions q where q.survey_id = $SID order by q.id" > "$TMP/q.tsv"
QR=$(awk -F'\t' '$2=="radio_opt"{print $1; exit}' "$TMP/q.tsv"); QA=$(awk -F'\t' '$2=="radio_opt"{id=$1} END{print id}' "$TMP/q.tsv"); QC=$(awk -F'\t' '$2=="check_opt"{print $1}' "$TMP/q.tsv")
QT=$(awk -F'\t' '$2=="textfield_s"{print $1}' "$TMP/q.tsv"); QQ=$(awk -F'\t' '$2=="quadratic_voting"{print $1}' "$TMP/q.tsv")
KR=$(awk -F'\t' '$2=="radio_opt"{print $3; exit}' "$TMP/q.tsv" | sed 's/{"\([A-Za-z]*\)".*/\1/')
KA=$(awk -F'\t' '$2=="radio_opt"{o=$3} END{print o}' "$TMP/q.tsv" | sed 's/{"\([A-Za-z]*\)".*/\1/')
KC=$(awk -F'\t' '$2=="check_opt"{print $3}' "$TMP/q.tsv" | sed 's/{"\([A-Za-z]*\)".*/\1/')
R="$TMP/resp"
check "landing page"                    "200" "$(code -b "$R" -c "$R" "$BASE/survey.php?surveyuuid=$UUID")"
check "start redirects to name form"    "302" "$(code -b "$R" -c "$R" "$BASE/survey_start.php?surveyuuid=$UUID")"
TR=$(csrf "$R" "survey_public.php?surveyuuid=$UUID")
check "registration requires CSRF" "403" "$(code -b "$R" -d 'user_name=Missing&user_email=no@example.com' "$BASE/survey_start.php?surveyuuid=$UUID")"
check "registration did not write" "0" "$(sql "select count(*) from public_survey_users where survey_id=$SID")"
check "private pages suppress referrers" "yes" "$(curl -sI "$BASE/survey.php?surveyuuid=$UUID" | grep -qi 'referrer-policy: no-referrer' && echo yes || echo no)"
check "retry invalid details" "302" "$(code -b "$R" -c "$R" -d "csrf_token=$TR" -d 'user_name=Test+Name&user_email=invalid' "$BASE/survey_start.php?surveyuuid=$UUID")"
check "keep name on retry" "yes" "$(curl -s -b "$R" -c "$R" "$BASE/survey_public.php?surveyuuid=$UUID" | grep -q 'value="Test Name"' && echo yes || echo no)"
TR=$(csrf "$R" "survey_public.php?surveyuuid=$UUID")
CHOICES="\"$QR\":\"$KR\",\"$QC\":[\"$KC\"],\"$QA\":\"$KA\",\"$QT\":\"hi\""
BEFORE="{$CHOICES,\"$QQ\":null}"
check "answers rejected before registering" "0" "$(post "$R" "$TR" save_answer -d "surveyuuid=$UUID" --data-urlencode "answers_json=$BEFORE")"
check "register name/email" "303" "$(code -b "$R" -c "$R" -D "$TMP/start" -d "csrf_token=$TR" "$BASE/survey_start.php?surveyuuid=$UUID" --data-urlencode 'user_name=<script>alert(1)</script>' --data-urlencode 'user_email=resp@example.com')"
ATTEMPT=$(sed -n 's/^Location: survey_start.php?attempt=\([a-f0-9]*\).*/\1/p' "$TMP/start")
submit_public() {
  local data=$1; shift
  post "$R" "$TR" save_answer -d "surveyuuid=$UUID&attempt=$ATTEMPT" --data-urlencode "answers_json=$data" "$@"
}
OVER="{$CHOICES,\"$QQ\":[6,0,0,0]}"
check "over-budget quadratic rejected" "0" "$(submit_public "$OVER")"
OPPOSITE="{$CHOICES,\"$QQ\":[1,1,0,0]}"
check "conflicting votes rejected" "0" "$(submit_public "$OPPOSITE")"
UNKNOWN="{\"$QR\":\"nope\",\"$QC\":null,\"$QA\":null,\"$QT\":null,\"$QQ\":null}"
check "unknown option key rejected" "0" "$(submit_public "$UNKNOWN")"
MISSING="{\"$QR\":\"$KR\",\"$QC\":[\"$KC\"],\"$QA\":null,\"$QT\":\"hi\",\"$QQ\":[0,0,0,0]}"
check "required question enforced" "2" "$(submit_public "$MISSING")"
INCOMPLETE="{\"$QR\":null,\"$QC\":null,\"$QA\":\"$KA\",\"$QQ\":null}"
check "missing optional field refused" "0" "$(submit_public "$INCOMPLETE")"
check "no partial response consumed" "0" "$(sql "select count(*) from survey_submissions where survey_id=$SID")"
VALID="{\"$QR\":\"$KR\",\"$QC\":[\"$KC\"],\"$QA\":\"$KA\",\"$QT\":\"=1+1 <img src=x onerror=alert(1)> I <3 this\",\"$QQ\":[4,0,0,3]}"
check "valid answers saved" "1" "$(submit_public "$VALID" -D "$TMP/submitted")"
check "second submission rejected" "0" "$(submit_public "$VALID")"
RECEIPT=$(awk 'tolower($1)=="x-survey-receipt:" {print $2}' "$TMP/submitted" | tr -d '\r')
check "confirmation issued" "200" "$(code -b "$R" "$BASE/survey_confirmation.php?receipt=$RECEIPT")"
check "confirmation is session bound" "404" "$(code -b "$A" "$BASE/survey_confirmation.php?receipt=$RECEIPT")"
check "confirmation omits invitation" "yes" "$(curl -s -b "$R" "$BASE/survey_confirmation.php?receipt=$RECEIPT" | grep -Fq "$UUID" && echo no || echo yes)"
check "completed link returns confirmation" "yes" "$(curl -sL -b "$R" "$BASE/survey_start.php?surveyuuid=$UUID" | grep -q 'Thank you!' && echo yes || echo no)"
check "link remains open for others" "yes" "$(curl -s -b "$A" "$BASE/survey.php?surveyuuid=$UUID" | grep -q 'Start survey' && echo yes || echo no)"

if [ -z "${LOCAL_MYSQL:-}" ]; then
  check "access logs omit survey parameters" "0" "$(docker compose logs --no-log-prefix web 2>/dev/null | grep -Fc "$UUID")"
fi

echo "# Reporting"
REPORT=$(curl -s -b "$J" "$BASE/index.php?page=survey_results&id=$SID")
check "report escapes respondent HTML"  "yes" "$(grep -q '&lt;img src=x onerror=alert(1)&gt;' <<<"$REPORT" && echo yes || echo no)"
check "report has no raw injected tag"  "no"  "$(grep -q '<img src=x onerror' <<<"$REPORT" && echo yes || echo no)"
curl -s -b "$J" -d "csrf_token=$T&identified=1" "$BASE/survey_export.php?id=$SID" > "$TMP/r.csv"
check "CSV has header + 5 rows"         "6" "$(wc -l < "$TMP/r.csv" | tr -d ' ')"
check "CSV quadratic answer readable"   "yes" "$(grep -q 'X: +4 / -0 | Y: +0 / -3' "$TMP/r.csv" && echo yes || echo no)"
check "CSV formula neutralised"         "yes" "$(grep -Fq "\"'=1+1 " "$TMP/r.csv" && echo yes || echo no)"
check "CSV keeps the respondent's text" "yes" "$(grep -Fq '<img src=x onerror=alert(1)> I <3 this' "$TMP/r.csv" && echo yes || echo no)"
check "CSV keeps the <18 option"        "yes" "$(grep -q ',<18' "$TMP/r.csv" && echo yes || echo no)"
curl -s -b "$J" -d "csrf_token=$T&identified=1" "$BASE/survey_export.php?id=$SID&layout=responses" > "$TMP/w.csv"
check "CSV by response: header + 1 row" "2" "$(wc -l < "$TMP/w.csv" | tr -d ' ')"
check "CSV by response: net votes"      "yes" "$(head -1 "$TMP/w.csv" | grep -q '\[X\]","[^"]*\[Y\]"' && tail -1 "$TMP/w.csv" | grep -q ',4,-3' && echo yes || echo no)"
check "report ranks by net votes"       "+4 net -3 net" "$(grep -o '[+-][0-9]* net' <<<"$REPORT" | paste -sd ' ' -)"

echo "# Users and roles"
check "short password rejected"         "0" "$(post "$J" "$T" save_user -d 'firstname=Sub&lastname=User&email=sub@example.com&contact=1&address=a&password=short&type=3')"
check "create subscriber"               "1" "$(post "$J" "$T" save_user -d 'firstname=Sub&lastname=User&email=sub@example.com&contact=1&address=a&password=subpass123&cpass=subpass123&type=3')"
ADMIN_ID=$(sql "select id from users where email='$ADMIN_EMAIL'")
SELF="id=$ADMIN_ID&firstname=Admin&lastname=User&email=$ADMIN_EMAIL&contact=1&address=a&type=1"
check "admin self password change requires confirmation" "3" "$(post "$J" "$T" save_user -d "$SELF&password=only-a-test")"
check "admin self email change requires confirmation" "3" "$(post "$J" "$T" save_user -d "$SELF&email=other@example.com&current_password=wrong")"
check "admin self confirmation accepted" "1" "$(post "$J" "$T" save_user -d "$SELF&password=$ADMIN_PASSWORD&current_password=$ADMIN_PASSWORD")"
check "duplicate email rejected"        "2" "$(post "$J" "$T" save_user -d 'firstname=Sub&lastname=User&email=sub@example.com&contact=1&address=a&password=subpass123&type=3')"
S="$TMP/sub"; TS=$(csrf "$S" login.php)
check "subscriber login"                "1" "$(post "$S" "$TS" login -d 'email=sub@example.com&password=subpass123')"
TS=$(csrf "$S" index.php)
check "subscriber cannot create users"  "403" "$(code -b "$S" -H "X-CSRF-Token: $TS" -X POST "$BASE/ajax.php?action=save_user" -d 'firstname=a&lastname=b&email=c@d.com&password=12345678&type=1')"
check "subscriber cannot download CSV"  "403" "$(code -b "$S" "$BASE/survey_export.php?id=$SID")"
check "subscriber admin page -> home"   "yes" "$(curl -s -b "$S" "$BASE/index.php?page=users" | grep -q 'Add New User' && echo no || echo yes)"
check "subscriber can edit own account" "1" "$(post "$S" "$TS" update_user -d 'firstname=Sub2&lastname=User&middlename=&email=sub@example.com&type=1')"
check "new email needs current password"  "3" "$(post "$S" "$TS" update_user -d 'firstname=Sub2&lastname=User&middlename=&email=sub.new@example.com')"
check "new password needs current one"  "3" "$(post "$S" "$TS" update_user -d 'firstname=Sub2&lastname=User&middlename=&email=sub@example.com&password=changed123&current_password=wrong')"
S4="$TMP/sub4"; T4=$(csrf "$S4" login.php); post "$S4" "$T4" login -d 'email=sub@example.com&password=subpass123' >/dev/null
check "change password"                 "1" "$(post "$S" "$TS" update_user -d 'firstname=Sub2&lastname=User&middlename=&email=sub@example.com&password=changed123&current_password=subpass123')"
check "this session stays signed in"    "200" "$(code -b "$S" "$BASE/index.php")"
check "other sessions are signed out"   "302" "$(code -b "$S4" "$BASE/index.php")"
check "change password back"            "1" "$(post "$S" "$TS" update_user -d 'firstname=Sub2&lastname=User&middlename=&email=sub@example.com&password=subpass123&current_password=changed123')"
check "role unchanged by update_user"   "3" "$(sql "select type from users where email='sub@example.com'")"
check "edit without password keeps it"  "1" "$(post "$S" "$TS" login -d 'email=sub@example.com&password=subpass123' >/dev/null; S2="$TMP/sub2"; T2=$(csrf "$S2" login.php); post "$S2" "$T2" login -d 'email=sub@example.com&password=subpass123')"
check "blank password cannot log in"    "3" "$(S3="$TMP/sub3"; T3=$(csrf "$S3" login.php); post "$S3" "$T3" login -d 'email=sub@example.com&password=')"
SUBID=$(sql "select id from users where email='sub@example.com'")
check "admin changes a role" "1" "$(post "$J" "$T" save_user -d "id=$SUBID&firstname=Sub&lastname=User&email=sub@example.com&contact=1&address=a&type=1")"
check "role change reflected immediately" "200" "$(code -b "$S" "$BASE/survey_export.php?id=$SID")"
check "new admin cannot delete self" "0" "$(post "$S" "$TS" delete_user -d "id=$SUBID")"
check "admin removes access" "1" "$(post "$J" "$T" save_user -d "id=$SUBID&firstname=Sub&lastname=User&email=sub@example.com&contact=1&address=a&type=3")"
check "revoked admin access is enforced" "403" "$(code -b "$S" "$BASE/survey_export.php?id=$SID")"

echo "# One response per person"
member_answer() {
  post "$S" "$TS" save_answer -d "survey_id=$SID" --data-urlencode "answers_json={\"$QR\":null,\"$QC\":null,\"$QA\":\"$KA\",\"$QT\":\"$1\",\"$QQ\":null}"
}
TS=$(csrf "$S" index.php)
check "first response"                  "1" "$(member_answer first)"
check "may respond again by default"    "1" "$(member_answer second)"
curl -s -b "$J" -d "csrf_token=$T&identified=1" "$BASE/survey_export.php?id=$SID&layout=responses" > "$TMP/w.csv"
check "CSV by response separates them"  "4" "$(wc -l < "$TMP/w.csv" | tr -d ' ')"
check "limit to one response"           "$SID" "$(post "$J" "$T" save_survey -d "id=$SID&title=Smoke&description=<p>desc</p>&start_date=$START&end_date=$END&one_response=1")"
check "another response refused"        "3" "$(member_answer first)"
check "respondent is told"              "yes" "$(curl -s -b "$S" "$BASE/index.php?page=survey_respond&id=$SID" | grep -q 'already responded' && echo yes || echo no)"

echo "# Lifecycle"
check "active survey cannot be deleted" "0" "$(post "$J" "$T" delete_survey -d "id=$SID")"
CID=$(post "$J" "$T" clone_survey -d "id=$SID")
check "clone survey"                    "yes" "$([ "${CID:-0}" -gt 0 ] 2>/dev/null && echo yes || echo no)"
if [ -n "$COVER" ]; then
  check "cloned cover copied" "5" "$(sql "select cover_id from survey_set where id=$CID")"
fi
check "cloned settings copied" "1 1" "$(sql "select one_response, (select count(*) from questions where survey_id=$CID and is_required=1) from survey_set where id=$CID" | tr '\t' ' ')"
check "cloned questions copied"         "5" "$(sql "select count(*) from questions where survey_id=$CID")"
# 140 long text fields exceed the maximum supported JSON size at full capacity.
sql "INSERT INTO questions (survey_id,section_id,question,type,frm_option)
    WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n<140)
    SELECT $CID,(SELECT MIN(id) FROM section WHERE survey_id=$CID),'Long','textfield_s','' FROM seq"
check "oversized survey remains a draft" "-1" "$(post "$J" "$T" activate_survey -d "id=$CID")"
check "verification settings saved" "$CID" "$(post "$J" "$T" save_survey -d "id=$CID&title=Verified&start_date=$START&end_date=$END&verify_email=1")"
check "verification requires email configured" "-2" "$(post "$J" "$T" activate_survey -d "id=$CID")"
check "failed activation not logged as success" "0" "$(sql "select count(*) from admin_audit where survey_id=$CID and event='activate_survey'")"
check "delete cloned draft"             "1" "$(post "$J" "$T" delete_survey -d "id=$CID")"
check "no orphaned questions"           "0" "$(sql "select count(*) from questions where survey_id=$CID")"
check "suspend survey"                  "1" "$(post "$J" "$T" suspend_survey -d "id=$SID")"
check "paused public link" "yes" "$(curl -s "$BASE/survey.php?surveyuuid=$UUID" | grep -q 'This survey is paused' && echo yes || echo no)"
check "paused member page" "yes" "$(curl -s -b "$S" "$BASE/index.php?page=survey_respond&id=$SID" | grep -q 'This survey is paused' && echo yes || echo no)"
sql "update survey_set set start_date=now()+interval 2 day, end_date=now()+interval 4 day where id=$SID"
check "activate future survey" "1" "$(post "$J" "$T" activate_survey -d "id=$SID")"
check "show opening date" "yes" "$(curl -s "$BASE/survey.php?surveyuuid=$UUID" | grep -q 'This survey opens on' && echo yes || echo no)"
check "scheduled status in builder" "yes" "$(curl -s -b "$J" "$BASE/index.php?page=survey_builder&id=$SID" | grep -q 'stage Scheduled' && echo yes || echo no)"
sql "update survey_set set start_date=now()-interval 4 day, end_date=now()-interval 2 day where id=$SID"
check "ended public link" "yes" "$(curl -s "$BASE/survey.php?surveyuuid=$UUID" | grep -q 'This survey has closed' && echo yes || echo no)"
check "ended survey is archived or reopened" "Ended" "$(curl -s -b "$J" "$BASE/index.php?page=surveys" >/dev/null; sql "select status from survey_set where id=$SID")"
check "reopening needs a later closing time" "0" "$(post "$J" "$T" activate_survey -d "id=$SID")"
check "reopen with a later closing time" "1" "$(post "$J" "$T" save_survey -d "id=$SID&title=Smoke&description=x&start_date=$START&end_date=$END" >/dev/null; post "$J" "$T" activate_survey -d "id=$SID")"
check "suspended survey ends on time" "Ended" "$(post "$J" "$T" suspend_survey -d "id=$SID" >/dev/null; sql "update survey_set set start_date=now()-interval 4 day, end_date=now()-interval 2 day where id=$SID"; curl -s -b "$J" "$BASE/index.php?page=surveys" >/dev/null; sql "select status from survey_set where id=$SID")"
check "expired link" "yes" "$(sql "update survey_link set is_expired=1 where survey_id=$SID"; curl -s "$BASE/survey.php?surveyuuid=$UUID" | grep -q 'This link has expired' && echo yes || echo no)"
check "another site cannot sign you out" "302 200" "$(code -b "$J" -c "$J" "$BASE/ajax.php?action=logout"; echo -n " "; code -b "$J" -c "$J" -X POST "$BASE/ajax.php?action=logout" >/dev/null; code -b "$J" "$BASE/index.php")"
check "logout redirects"                "302" "$(code -b "$J" -c "$J" "$BASE/ajax.php?action=logout" -d "csrf_token=$T")"
check "session gone after logout"       "302" "$(code -b "$J" "$BASE/index.php")"

echo
echo "passed: $PASS  failed: $FAIL"
[ "$FAIL" -eq 0 ]
