# Changelog

本檔案記錄 `local_tm_course`（TM Course Management Plugin）的版本變更。
格式參考 [Keep a Changelog](https://keepachangelog.com/)，版本號對應 `local_tm_course/version.php` 的 `$plugin->release`。

## [5.29.31] - 2026-12-16 - Sync Moodle「教室未開放」to TCMS calendar

### Added
- Moodle-owned `room_closed` occupancy now pushes to TCMS as `kpiArea=教室借用` / `countForKpi=false` (create, update, delete, reconcile backfill).

### Changed
- TCMS-owned occupancy (`tcms_sync_status=from_tcms`) still does **not** push back to TCMS (avoids duplicate calendar rows).
- Standard course → A-1 sync rules unchanged. Classroom conflict checks unchanged.

### Acceptance
- Owner 2026-12-16：「測試沒問題了，課程外掛跟tcms可以走結案程序」。PR #25 merged to `main` (`2ce3aab`). TCMS side: `production-20261216-0850` / MR !65.

## [5.29.30] - 2026-12-08 - Admin batch seat holds auto-approve

### Changed
- Admin batch enrol also auto-approves unnamed seat holds (`卡位`). They no longer stay pending for a second review click. Dedicated-class initial rows stay pending.

## [5.29.29] - 2026-12-08 - Admin batch enrol auto-approves

### Changed
- Users with `local/tm_course:manage` (and site admins) approve real learners when they submit batch enrol. They no longer need a second pass on the enrolment review page.
- Sales batch enrol still creates pending rows. Prerequisite bypass remains site-admin only. Dedicated-class initial rows stay pending.

## [5.29.28] - 2026-12-08 - Review badge counts list rows

### Changed
- The review-entry badge `(N)` counts pending session rows plus pending dedicated-class applications, not the number of learners waiting inside a session.

## [5.29.27] - 2026-12-03 - Calendar cancel button matches the roster button

### Fixed
- On the homepage calendar detail, Cancel session uses the same height, type size, weight, radius, and padding as View enrolment status. The two sit on one row with a gap, and Cancel stays red. Narrow screens wrap the row inside the tooltip.

### Not changed
- Cancellation rules, permissions, and the database are unchanged.

## [5.29.26] - 2026-12-03 - Cancel review: shared locks and one notice

### Fixed
- Admin approval and seat-to-learner linking now take the same session lock as requester cancellation, self-enrolment, and batch enrolment. A rejected or cancelled row cannot become a current learner while that cancellation is being checked.
- The reviewer notice is claimed in the database before it is sent. A retry after the claim does not send a second copy. A failure before the send clears the claim so the notice can still go out once.

### Not changed
- The 5.29.25 columns are unchanged. This upgrade does not rewrite sessions, applications, or enrolment rows.

## [5.29.25] - 2026-12-03 - Requester can cancel an empty dedicated session

### Added
- The original dedicated-class requester can cancel one approved standard session that has not started and has no current learners. The tracking detail and the homepage calendar detail use the same check. A reason is required, and the canceller, time, and reason stay on the session row.
- Cancelling the last remaining session of that application marks the application cancelled. A partial cancellation leaves the application approved. Reviewers are notified once. TCMS, group, and attendance cleanup run after the local save and can be retried without sending the notice again.

### Not changed
- Administrator session deletion, withdrawing a pending application, and cancelling one batch enrolment stay on their existing paths. Older administrator removals do not gain an invented actor or reason.

## [5.29.24] - 2026-12-03 - Sales role editor is single-select

### Changed
- Sales can choose only one adjustable system role. Choosing another replaces the previous one, and "None" removes it. A save that names more than one role changes nothing. The site-administrator editor still allows several roles.

## [5.29.23] - 2026-12-03 - Protected roles count only at site level

### Changed
- A protected role locks system-role editing only when that role is assigned at the site level. The same role in a course, category, or activity no longer hides the edit control or blocks a save. Those assignments are left unchanged.

## [5.29.22] - 2026-12-03 - Sales role multi-select and protected-role hint

### Fixed
- The role editor keeps every checked role. Several roles in the administrator's list can be added or removed together, and the confirmation lists all of them. Roles outside that list, and course roles, stay as they are.
- A sales user who cannot edit someone still sees that person's system roles. Hovering the text explains whether the block is the sales user, a site administrator, or a protected role. A protected role assigned only in a course does not appear in the system-role column.

### Not changed
- Grading-request update times already stored before 5.29.21 are left as they are. Reloading the queue or the next 10-minute sync does not rewrite `timemodified` when status and learner progress are unchanged.

## [5.29.21] - 2026-12-03 - Grading sync and sales system-role changes

### Added
- Users who already have batch enrolment access can grant and remove the system roles an administrator lists on the existing permissions page. The list starts empty.
- Site administrators, the signed-in sales user, and anyone holding a configured protected role stay read-only for sales. A role cannot be in both lists. Sales see only the roles they may change, confirm the additions and removals, and the plugin does not grant `moodle/role:assign`.
- Role changes are system-context assignments only and are recorded by Moodle's own role logs. Course roles, batch enrolment, and the site-admin role editor are unchanged.

### Fixed
- The 10-minute grading sync still revisits open and completed requests. It no longer rewrites the request, learner rows, or `timemodified` when status and learner progress are unchanged, and it does not send a completion notice for that pass.
- A real transition into completed still notifies and sets `timecompleted` to that transition, including a later completion after a new ungraded attempt reopens the request.
- Deleting the activity on an already completed request records that the activity is gone without sending another completion notice or replacing `timecompleted`.

## [5.29.3] - 2026-10-21 - Site admin prereq bypass and auto-approve

### Changed
- Moodle site administrators may again batch-enrol learners who lack prerequisites. Those rows are approved immediately (not pending). Bypass and auto-approve are written to enrolment notes. Non–site-admin manage and sales roles still cannot bypass. Cancel already went straight to cancelled; unchanged.

## [5.29.2] - 2026-10-21 - Pre-hold badge, absence-hold restore, void placeholders

### Fixed
- Marking prerequisite A absent now pauses B, and marking A present again clears that pause. The sync no longer excludes A’s enrolment id (that blocked restore). mod_attendance errors no longer skip the hold update.
- Review desk board shows hold dimming and the named reason. Pre-hold rows show「先修預卡位」and the dependent course when qualification is only an approved earlier session.
- Unnamed placeholder seats no longer count toward valid / confirmed headcount, so seat-only sessions lapse on class day.
- Grading-overdue recipients are「被指派批改者」and approvers only; the assignee is not forced when unchecked.

## [5.29.1] - 2026-10-21 - Online roster count, grading overdue notice

### Fixed
- On a video session, the enrolled count and the learner list now use the same review scope. A status filter that hides every row says so, instead of「查無報名紀錄」. No desk is created for video sessions.

### Added
- Optional grading-overdue notice. Admin turns it on and sets a positive number of days after a real instructor assignment. Recipients and wording use the existing notification settings. Each assignment cycle sends once. Reassignment starts again. Rows whose assignment time was only backfilled are skipped.

## [5.29.0] - 2026-10-20 - Prerequisite gate, absence hold, empty session label

### Fixed
- Real learners are prerequisite-checked on every enrolment entry, including site-admin batch. A dedicated-class co-bundle waiver applies only to learners on that application. An issued certificate counts as course completion.

### Added
- Marking a prerequisite session absent pauses dependent enrolments (`prereq_absence_hold`) without deleting the row or desk. Marking present again restores that pause only. Manual cancellations stay cancelled.
- On the class-day midnight, a shut session with no valid learners shows「本課程無人報名，已失效」and rejects new enrolments. Sessions that still have valid learners stay「已截止」.

### Notes
- 版號 `2026102000`。升級新增 `local_tm_course_enrolments.prereq_absence_hold`。不 merge `main`。

## [5.28.11] - 2026-10-08 - Survey respondent names and quiz finished-attempt grades

### Changed
- Class prep and live survey results list signed-in learner names and guest emails for that session only. Counts are total responses, signed-in learners, guests, and eligible learners separately.
- Quiz grading uses only finished attempts. A null `sumgrades` on the highest finished attempt stays ungraded and does not fall back to an older score or the gradebook.

### Notes
- 版號 `2026100806`。無 DB 變更。`mod_assign` 仍走 gradebook。不 merge `main`。

## [5.28.10] - 2026-10-08 - Survey stats share one filter dataset

### Fixed
- Question charts use the same survey, course, session, date, and mapped filters as the summary and Excel export. A newer questionnaire version no longer hides answers that were submitted on an older version.

### Notes
- 版號 `2026100805`。無 DB 變更。不 merge `main`。

## [5.28.9] - 2026-10-08 - Survey results require a selected survey

### Changed
- Admin survey results stay empty until a survey is selected. Excel export refuses to download without a survey.
- Version ID, raw session ID, and email filters are removed from the results page. Session filter shows date, time, and course name for that survey.

### Notes
- 版號 `2026100804`。無 DB 變更。Excel Responses 仍含 Email 欄。不 merge `main`。

## [5.28.8] - 2026-10-08 - Word cloud uses whole answers

### Fixed
- Free-text word cloud counts each full response as one item. Repeated identical text grows in size. Chinese and English are not split into words.

### Notes
- 版號 `2026100803`。無 DB 變更。不 merge `main`。

## [5.28.7] - 2026-10-08 - Fix survey_viz html_writer namespace

### Fixed
- `survey_viz` calls global `\html_writer` so live results and admin charts no longer throw `local_tm_course\html_writer` not found.

### Notes
- 版號 `2026100802`。無 DB 變更。不 merge `main`。

## [5.28.6] - 2026-10-08 - Shared survey result charts

### Added
- Shared result cards (`survey_viz` + local `survey_viz.js`): pie/bar for choice questions, vertical bars for 1–5 scales, word cloud and full list for free text.
- Used by admin `survey_results.php` (existing filters) and session live results.

### Notes
- 版號 `2026100801`。無 DB、無外部 CDN。不 merge `main`。

## [5.28.5] - 2026-10-08 - Session live survey results

### Added
- Class prep post-class card: “View live results” for the current session only (attendance permission).
- Live page polls aggregates about every 9 seconds. No filters, Excel, names, or emails.

### Changed
- Class prep response counts show mapped learner responses versus approved headcount, plus other (unmatched) responses, instead of total/eligible.

### Notes
- 版號 `2026100800`。無 DB schema 變更。不 merge `main`。

## [5.28.4] - 2026-10-07 - Fix bento history fullname() warning

### Fixed
- `get_send_history()` loads all Moodle name fields via `get_all_user_name_fields()` so `fullname()` no longer triggers a debug warning.

### Notes
- 版號 `2026100704`。無 DB schema 變更。不 merge `main`。

## [5.28.3] - 2026-10-07 - Bento send history + safe survey delete

### Added
- Table `local_tm_course_bento_log`: append-only successful lunch-request send history per session; shown next to the class_prep send button.
- Survey list Delete: allowed only when unused (no session pin / response); otherwise blocked with disable guidance.

### Notes
- Upgrade savepoint `2026100703` / release `5.28.3`。不 merge `main`。

## [5.28.2] - 2026-10-07 - Survey UX / admin flow

### Changed
- Course assignment no longer silently steals a course from another survey; save is blocked with a clear error; server-side `assert_courses_assignable` runs before other writes.
- Survey admin editor: basics card + content sections with collapsed question cards (edit to expand).
- Survey list: Copy creates an independent survey (structure only; no courses / responses / pins / tokens).
- Learner survey fill UI hierarchy (sections, numbering, scale / choice layout).
- Class prep: “Pre-class tasks” (attendance / bento / equipment) + “Post-class survey” card (status, counts, open/close, projection).

### Notes
- 版號 `2026100702` / release `5.28.2`。無 DB schema 變更；未改 Excel export。Owner UX 驗收 OK。不 merge `main`。

## [5.28.1] - 2026-10-07 - Fix survey Excel export (Moodle excellib)

### Fixed
- Phase 4 Excel download used `send_file()` without loading `filelib.php`, and bypassed Moodle `excellib`. Export now uses `MoodleExcelWorkbook` from `lib/excellib.class.php` (two sheets: Responses, Statistics; same filters as results UI).

### Notes
- 版號 `2026100701`。Phase 3／Phase 4 篩選與題型統計未改。Excel 待 Owner 重新下載驗收（不自行標 PASS）。

## [5.28.0] - 2026-10-07 - Survey Phase 3+4 (Email Quick Access, board, stats)

### Added
- Email quick-access survey (`survey.php?t=TOKEN`) without login; email step then questionnaire.
- Session survey tokens (`local_tm_course_svtok`); open / close / regenerate on projection board.
- Projection board (`admin/survey_board.php`) + progress JSON; class prep link.
- Results / filters / question stats (`admin/survey_results.php`) and Excel export.
- Scheduled task `pin_session_surveys` (every 15 minutes).

### Changed
- `svresp`: add `email` + `mapped`; drop unique `enrolid`; unique `(sessionid, versionid, email)`.
- `submit_response` delegates to `submit_response_by_email`; FILL requires token enabled.

### Notes
- 版號 `2026100700` / release `5.28.0`。不 merge `main`。Batch-account email / force-password untouched.

## [5.27.6] - 2026-10-06 - Email logos via Moodle theme/image.php

### Changed
- Batch-account HTML email logos now use Moodle `$OUTPUT->image_url(..., 'local_tm_course')` → `/theme/image.php/...` (no hand-built URL).
- Training Center logo renamed to `pix/email/training_center_logo.jpg` to match JPEG magic bytes (bytes unchanged).
- Removed unused logo workarounds: `email_logo.php`, `email_logo_assets.php`, `emaillogo` pluginfile branch, data-URI / CID logo paths.
- Outbound mail remains Moodle `email_to_user()`; force-password preference / Survey / email copy layout unchanged.

### Notes
- 版號 `2026100606`。不 merge `main`。

## [5.27.5] - 2026-10-06 - Restore email delivery + data-URI logos

### Fixed
- Reverted batch-account outbound mail to Moodle `email_to_user()` after 5.27.4 custom PHPMailer/CID path failed to deliver (`send()` false with no fallback).
- Logos embedded as `data:image/...;base64,...` in HTML (no pluginfile HTTP, no custom mailer).

### Notes
- 版號 `2026100605`。強制改密碼／Survey 未改。不 merge `main`。

## [5.27.4] - 2026-10-06 - CID-embedded email logos

### Fixed
- Batch account HTML email embeds logos as CID attachments (no public HTTP fetch). Addresses live `pluginfile` `filenotfound` when opening img URLs.
- Hardened `emaillogo` pluginfile handler (runs before login/context gates; flexible args; base64 fallback if disk image invalid).

### Notes
- 版號 `2026100604`。強制改密碼／Survey／文案 layout 未改。不 merge `main`。

## [5.27.3] - 2026-10-06 - Email logos via public pluginfile

### Fixed
- Logo URLs now use Moodle core `pluginfile.php` + `local_tm_course/emaillogo` (no login). Live site returned HTTP 404 for `/local/tm_course/email_logo.php` (file not on disk, same as missing PHP).
- Logo bytes embedded in `email_logo_assets.php` as fallback; correct Content-Type from magic bytes (Training Center file is JPEG despite `.png` name).

### Notes
- 版號 `2026100603`。不改 Survey／強制改密碼／Email 文案 layout。不 merge `main`。

## [5.27.2] - 2026-10-06 - Email logo public endpoint + force password preference

### Fixed
- Batch account HTML email logos: serve via public `email_logo.php` (no login) after direct `/pix/email/*.png` returned HTTP 404 on the test site.
- New batch learners: set Moodle preference `auth_forcepasswordchange=1` so first login forces password change (replacing incorrect `user.forcepasswordchange` column write).

### Notes
- 版號 `2026100602`。原始 Logo 檔未改動。不 merge `main`。

## [5.27.1] - 2026-10-06 - 整合問卷 + 批次建帳 HTML Email

### Added
- 同一釋出版同時包含課程問卷 V1 Phase 1／Phase 2 與 `batch_account_created` 品牌化 HTML Email。

### Notes
- 版號 `2026100601`（高於 survey `2026100600` 與 email `2026100152`）。
- `upgrade.php` 依序保留 email savepoint `2026100152` 與問卷 `2026100200`／`2026100600`。
- 分支：`feature/course-survey-admin-integrated`。不 merge `main`。

## [5.25.1] - 2026-10-06 - 批次建帳通知 HTML Email

### Changed
- `batch_account_created` 改為品牌化 HTML Email（雙 Logo、帳號／密碼醒目區、Sign in／Forgot password 按鈕），並保留 plain-text fallback。
- 管理員仍可編輯主旨與收件對象；內文版面改為系統固定，既有 body 設定保留但不參與寄信。

### Notes
- 版號 `2026100152`（高於 `main` 5.25.0 / `2026100151`，低於問卷分支 `2026100200`）。無資料表變更。
- 建帳、隨機初始密碼、`forcepasswordchange`、learner／submitter 收件邏輯不變。

## [5.25.0] - 2026-10-02 - 授課語言同步合進 main

### Notes
- 已驗收的 TCMS `teachingLanguage` 合進當時的 `main`（5.24.9 / `2026100100`）。
- 版號 `2026100151`：高於 5.24.9，也高於先前發布 ZIP 的 `2026100150`，並低於未發布問卷的 `2026100200`。沒有新的資料庫升級步驟。

## [5.21.1] - 2026-10-02 - TCMS 場次授課語言

### Added
- Moodle → TCMS 場次 payload 新增 `teachingLanguage`，直接使用場次 `teaching_language`（`zh_tw` 或 `en`），並納入同步 hash。
- API 路徑與原有欄位名稱不變。既有場次沿用建立／修改後推送、單筆重送，以及對帳排程。

### Notes
- 版號 `2026100150`。高於 `main` 5.21.0（`2026091500`），低於未發布問卷分支的升級點 `2026100200`（5.22.0）。本次沒有資料表或 upgrade 步驟，不包含問卷。

## [5.21.0] - 2026-09-15 - Attendance 二元成績同步

### Added
- 點名同步 `attendance_log` 後，重掃該學員在同一 Attendance 活動的全部紀錄：任一 Present → Gradebook 100%；無 Present → 0%。
- Present 以 status acronym／穩定描述判斷（不含 Late／Absent／Excused）。
- PHPUnit：`tests/attendance_binary_grade_test.php`。

### Notes
- 使用既有 `mod/attendance` grade item（`grade_update`）；不呼叫原生平均 `attendance_update_users_grade`；本階段不做原生頁事件回補。

## [5.20.8] - 2026-09-11 - 學員服務申請追蹤

### Added
- 業務在 Dashboard「學員服務」與左側導覽可進「申請追蹤」，查看自己送出的批改申請。

## [5.20.7] - 2026-09-11 - Dashboard 分組用詞

### Changed
- 首頁分組改為「既有課程」「客制專班」「學員服務」；按鈕名稱不變。

## [5.20.6] - 2026-09-11 - 被分派同事不可再分派

### Fixed
- 被分派同事即使 Moodle 角色帶有 `manage`，該單也不再顯示分派／駁回／復原。網站管理員仍可改派。

## [5.20.5] - 2026-09-11 - 被分派者待批改數字修正

### Fixed
- 被分派者若同時具 admin／manage，先前 N 只算未分派單，分派後數字是 0。改為優先顯示分派給自己、尚未評完的作業／測驗列數，並進入「指派給我」。

## [5.20.4] - 2026-09-11 - 同事待批改數字改為待評分列數

### Changed
- 被分派同事的「待批改 (N)」改為尚未評完的作業／測驗筆數，不再用申請單張數。

## [5.20.3] - 2026-09-11 - 分派負責人與改派紀錄

### Added
- 申請詳情狀態列顯示目前負責人與分派時間；改派後列出先前與目前分派紀錄。

## [5.20.2] - 2026-09-11 - 申請頁預覽成績與 Dashboard 名稱

### Changed
- Dashboard／導覽／申請頁名稱改為「作業/測驗批改申請」。
- 搜尋與勾選學員時即顯示該份作業／測驗是否已評分與分數，不必先送出申請。

## [5.20.1] - 2026-09-10 - 復原申請語言字串

### Fixed
- 補上已駁回／已取消單據「復原申請」的語言字串；升級外掛後會重載字串快取。

## [5.20.0] - 2026-09-10 - 業務批改申請

### Added
- 業務可在連動課程中查已繳交的作業／測驗並送出批改申請；admin 分派有課程批改權限的同事，或自己開始批改。
- 同事從外掛進入 Moodle 原生評分；成績與進度（如 `3/5`）回寫申請單給業務查看。
- 首頁 Dashboard「申請批改」「待批改 (N)」與左側導覽數字；通知併入既有通知設定頁。

### Docs
- `docs/SPEC.md` §58、`docs/FEATURE_LOG.md`。

## [5.19.3] - 2026-09-03 - 業務可看全部視訊連結按鈕

### Changed
- 具批次報名權限者（capability 或指定權限規則）可於前台場次列表直接看到所有「視訊且已填連結」場次的「加入視訊課程」按鈕，不需本人已報名。

### Docs
- `docs/SPEC.md` §13、`docs/FEATURE_LOG.md`、`README.md` 角色權限。

## [5.19.2] - 2026-09-01 - 逾期提醒可啟用／關閉

### Added
- 通知與自動化設定新增「啟用逾期提醒」checkbox（`reminder_threshold_enabled`，預設開啟）。
- 關閉後，`remind_pending_enrolment` 排程與通知 helper 不會發送逾時未審提醒；開啟時仍依「逾期提醒時間閾值」判斷。

### Docs
- `docs/SPEC.md` M5-N3、`docs/FEATURE_LOG.md`。

## [5.19.1] - 2026-08-27 - 點名名單姓名可連到 Moodle 個人檔

### Added
- 上課準備／點名畫面（`class_prep.php`）：有真實帳號的學員姓名改為連結，開新分頁至 `/user/profile.php`，方便講師查看信箱等基本資料。
- 僅出現於點名畫面（頁面已以 `user_can_attendance()` 把關）；「查看報名狀況」等其他名冊不變。
- 純卡位（無 `linked_userid`）維持純文字、不設連結。

### Docs
- `docs/SPEC.md` §57、`docs/FEATURE_LOG.md`。

## [5.19.0] - 2026-08-26 - TCMS 同步改指向公司 VM

### Changed
- TCMS 預設 API base URL 改為 `https://tcms.tm-robot.com`（API 根網址；不可含前端 `/Project/`）。
- 升級時若仍為舊 Firebase 預設或含 `tcms-e49a5`／誤填 `/Project/`，自動遷移／正規化。
- CORS 白名單改允許 VM origin `https://tcms.tm-robot.com`（移除 Firebase Hosting 網域）。
- 補同步排程 `sync_tcms_sessions` 改為每小時 `:15` 醒來，仍由 `tcms_sync_reconcile_interval` 決定是否真正對帳（「每小時／每 6 小時」設定才有效）。
- Payload 增補 `source=moodle`；持續傳送 `customerNames`／`customerCount`／`studentCount`／`studentsReached` 等既有欄位。
- Schema 讀取失敗仍走快取／fallback，不阻擋場次同步。

### Added
- `classes/tcms_endpoint.php`：URL／Bearer header／必填 payload key 純函式。
- `tests/tcms_sync_test.php`、`scripts/tcms_sync_unit_test.php`。

## [5.17.5] - 2026-08-10 - 實體額滿改回人數制／Admin 可無視額滿

### Changed
- 實體場次 `STATUS_FULL` 改以「已核准人數 ≥ 建議名額（桌×每桌人數）」判斷，不再以「每桌至少一人」關門。
- 學員自主報名與業務批次：人數尚未額滿即可報名；額滿後關閉。
- 具 `local/tm_course:manage` 的管理員路徑（手動批次、專屬班核准寫入等）可無視額滿與截止／關閉。
- 升級 `2026081001`：重算既有 OPEN/FULL 場次狀態。

### Docs
- `docs/SPEC.md` §56。

## [5.16.2] - 2026-07-16 - 首次匯入 GitHub（Baseline）

這是本外掛第一次納入 Git 版本控制，過去的開發歷史都記錄在
`local_tm_course/db/upgrade.php`（目前累積 120+ 個版本節點，自 2026-03-31 起）。
以下為匯入當下的功能總覽與近期重點，之後每次更新版本，請在本檔案最上方新增一個條目。

### 功能總覽

- **場次管理**：實體/線上課程場次建立、批次建立、跨日切分、教室與桌位管理
- **報名流程**：一般報名、批次報名、報名審核（核准/拒絕）、取消/重新報名
- **前置課程規則**：AND/OR 條件、指定活動、TM 已啟用課程的前置檢查
- **專屬開班預約（Dedicated Class Reservation）**：3 階段流程（基本資料 → 月曆編排 → 課前資料檢核），支援草稿/正式送出
- **課前資料檢核**：依課程分群出題、授課型態分流、圖片/文件審核（通過/未通過、狀態持久化）
- **出缺席管理**：簽到名冊、Bento 通知整合、午餐登記
- **通知系統**：Email + Bento 通知、課前提醒、範本編輯器
- **憑證（Certificate）**：整合 `mod_customcert` 產生課程證書
- **TCMS 整合**：欄位對應、Phase 1 同步欄位、下拉選單對應課程類型/教室，管理端「立即同步至 TCMS」按鈕
- **權限管理**：角色（Admin / Sales / Learner）與自訂規則（idnumber / institution / name_contains）
- **多語系**：en / zh_tw / zh_cn / de / fr / ja / ko

### 近期重點（節錄自開發紀錄）

- 2026-07：TCMS 同步 Phase 1 欄位、下拉選單對應、立即同步按鈕
- 2026-06：前置課程規則 JSON 化、專屬開班批次報名審核連結、出缺席名冊 + Bento 午餐登記
- 2026-05：預約行事曆排程鏈接（chain-after-previous）、線上教室對應、場次名冊查看
- 2026-04：實體課程 Auto 模式自動排課、課程連動預設課時、跨日場次顯示優化

### 環境資訊

- Moodle 相容性：3.9+（已於 3.10.4 / PHP 7.2.24 測試）
- 授權：GNU GPL v3 or later

---

## 2026-04-22

### Added
- 專屬開班預約流程升級為 3 階段：`基本資料 (1/3)` → `月曆編排 (2/3)` → `課前資料檢核 (3/3)`
- 課前資料檢核題目依「所選課程」分群呈現，並套用授課型態分流（onsite/online/both）
- 管理端新增獨立「課前資料檢核」審核頁：圖片縮圖 + 新分頁開原圖、Word/PDF 等檔案下載、每檔可標記 `通過 / 未通過`、狀態持久化（離開再回來可續審）
- 業務端「申請明細」新增課前資料檢核結果區塊：顯示每題檔案與審核狀態，支援同一申請直接重傳單題檔案（重傳後狀態重置為待審核）

### Changed
- 客製需求審核備註優化：核准/駁回不再因空值覆蓋既有備註；管理員在已核准/已駁回狀態仍可編輯並儲存備註；業務端明細可持續看到最新審核備註
- 語系穩定性提升：多語系 key 已與 `en` 對齊補齊；關鍵頁面採 `string_exists + fallback`，避免部署未同步時噴 `Invalid get_string`

---

## 2026-04-09

### Added
- 實體課程切換為 Auto 模式時：自動帶入開始時間 `09:30`；依「關聯 Moodle 課程」預設課時 + 午餐 1 小時計算結束日期/時間；套用 `physical_daily_limit` 進行跨日切分
- 前台開課場次卡片（實體）顯示備註：`備註：包含用餐時間 1 小時`

### Fixed
- `課程連動設定` 的「預設課時」儲存後可正確回顯（不再回退舊值）
- 跨日場次在前台顯示含日期的起訖時間，避免誤讀

---

## 版本紀錄格式（未來更新請依此格式新增條目）

```
## [x.y.z] - YYYY-MM-DD

### Added
- 新功能

### Changed
- 既有功能的調整

### Fixed
- Bug 修正
```
