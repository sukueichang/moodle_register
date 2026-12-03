# BUGFIX_LOG — 缺陷回報、根因與解法（回歸檢查清單）

> **文件角色：** 每次使用者回報問題後，記錄現象／根因／解法／預防準則。  
> **使用時機：** **每次開發或修 bug 開工前**，先掃本檔「強制檢查清單」與近期條目，確認不會重踩。  
> **來源：** 由原 `lesson-learned.md` 全量移植，並持續追加。  
> **相關：** [`DEV_WORKFLOW.md`](DEV_WORKFLOW.md)／[`FEATURE_LOG.md`](FEATURE_LOG.md)／[`SPEC.md`](SPEC.md)

---

## 強制檢查清單（開工前必跑）

- [ ] 新增資料表：表名長度 **≤ 28**（Moodle XMLDB）
- [ ] 新增 CHAR 欄位：禁止 `NOTNULL + DEFAULT ''`
- [ ] 新增 `AJAX_SCRIPT`：`require_login()` 後立刻 `$PAGE->set_context()`
- [ ] `get_records_sql()`：第一欄必須唯一（通常 `id`）
- [ ] PHP closure：`use (...)` 是否帶齊外層變數
- [ ] 新增 `get_string` key：至少同步 `lang/en` + `lang/zh_tw`；關鍵頁用 fallback-safe
- [ ] 破壞性操作：二次確認 + 後端驗證
- [ ] 視訊專屬開班：期望開始時間是否被改動？衝突應跳日而非改時分
- [ ] 專屬開班學員數：是否只計「帳號存在且先修通過」者？
- [ ] 專屬開班學員：正式名單／既有課程報名審核不得以 `reservation_initial_enrol=1` 排除；僅 `from_resv` 專屬審核可只列初審
- [ ] 先修放寬：整課規則是否同時認「已完成／approved 且 end≤start／專班共包」？pending 不可算
- [ ] 先修取消／駁回後：依賴之後課是否連帶取消並通知學員＋業務？
- [ ] 同課程互斥：已結束場次（endtime 已過）的 approved 不應擋重報；駁回／取消本來就不擋
- [ ] Windows 打包 zip：用 `tar.exe`，內部路徑必須是 `/` 而非 `\`（完整步驟見 [`DEV_WORKFLOW.md`](DEV_WORKFLOW.md) §4）
- [ ] 升級頁 `cURL`／遠端 plugin API 錯誤 ≠ DB 升級失敗，可繼續本地升級
- [ ] 設備檢查 status：未選／正常不顯示備註、Checklist、ⓘ；僅異常展開。後台排除方法／外單位支援 textarea 必須用 `.value` 綁定，placeholder 不可長得像匯入內容
- [ ] 報名審核清單的申請日期用報名列 `timecreated`，不用場次 `starttime`、不用 `timemodified`。刪除仍有報名的場次只設 `removed=1`，不得刪報名列，也不得把報名狀態改成拒絕
- [ ] `get_role_users()` 沿用預設姓名排序時，`$fields` 必須含 `u.id`（第一欄）以及 `u.firstname`、`u.lastname`。只選 `u.id` 會在 `redirect()` 前印出 debugging

---

## 2026-12-03 — 已完成批改申請的更新時間被例行同步推進

### 問題現象
多筆早已完成、不同課程的批改申請，更新時間被同一輪同步改成最新時間。這些申請沒有新的評分內容。

### 根因
`sync_request()` 在活動仍存在時，不論狀態與學員列有沒有變，都會寫入 `timemodified`。排程每 10 分鐘重掃未完成與已完成申請。完成信只在「這次才變成已完成」時發送；活動刪除那條以前即使已經完成也會再發信並覆寫 `timecompleted`。

### 解法
同步先比較 `status`、`activitygone` 與各學員列 `itemstatus`。沒有變化就不寫資料庫、不發信。真正從未完成變成已完成才通知，並更新 `timecompleted`。已完成申請遇到活動刪除時不發信、不改完成時間。不回寫既有列的舊時間。

### 預防
回歸測試見 `grading_sync_decision_test.php`。重掃已完成申請可以保留，但不得把「有跑過同步」當成資料變更。

---

## 2026-11-10 — 實體場次桌次看板看不到課前檢核入口

### 問題現象
業務批次報名 Maintenance Training 後，管理員在「報名與專屬開班審核」的實體場次看到待審學員與核准按鈕。按下核准出現「此報名之課前檢核資料尚未完成送出」，畫面上找不到檢核資料。

### 根因判斷
審核頁 `admin/session_verification_review.php` 已存在，權限與報名核准相同。實體場次預設是桌次卡片；「檢核」按鈕只在下方收合的名單表。批次報名會先建立 `submitted = 0` 的提交，業務若離開填寫頁，沒有入口回到同一筆提交。`actor_userid` 就是原送出人。

### 解決方式
- 桌次卡片與未分配區，對有提交編號的報名連到既有審核頁，並以一次查詢顯示未送出、已送出待審、必填未通過、必填已通過。批次提交標示「本批共用」。
- 批次報名頁只列出目前使用者自己尚未送出的提交，連回既有填寫頁，不新建提交、不重覆報名。
- 填寫頁仍只允許原送出人；網站管理員的既有例外保留，沒有把核准或管理權限當成可代填。
- 未送出與必填未通過仍不可核准。沒有改資料表。版本 **5.29.16** / `2026111001`。

### 預防準則
- 場次報名檢核與專屬開班檢核是兩套資料。新入口要放在管理員實際操作的畫面上，不能只放在收合表格。
- 補交必須沿用原 `vq_submission_id`。辨識不到原送出人時不可改成所有業務都能開。
- 業務補件入口放在「批次報名追蹤 → 申請明細」整頁上方，不放在每一位學員旁邊，也不放在批次報名表單上方。

### 後續調整
業務認為批次報名頁的提示太隱晦。檢核資料是整筆批次共用，所以放在申請明細表格上方的一顆「檢核資料」按鈕，並拿掉「在操作欄點補件」那段說明。學員列只留姓名、信箱、葷素的「補件／基本資料」與「取消報名」。同一頁若有多筆尚未送出的批次，每筆一顆按鈕。尚未送出才顯示；點下去仍是原填寫頁，權限不變。

專班申請明細另外給原申請人一顆「取消申請」。只在仍待審、且還沒建立場次時可按。後端核對申請人，網站管理員代看不能代取消。狀態寫入既有 status 欄的 3（已取消），不新增欄位。已取消的申請不再出現在管理員待審清單，核准與拒絕也會被擋下。原紀錄版本 **5.29.18** / `2026111003`。接到已發布的 5.29.19 時，版本為 **5.29.20** / `2026111601`，待審數量同時排除 status 3。

---

## 2026-11-10 — 5.29.15 升級因資料表名稱過長失敗

### 問題現象
測試站升級 5.29.15 時失敗：`Invalid table name {local_tm_course_enrolment_logs}: name is too long. Limit is 28 chars.` 位置在 `db/upgrade.php` 的 `create_table`。

### 根因判斷
表名 30 字，超過 Moodle XMLDB 28 字上限。名稱檢查發生在 `CREATE TABLE` 之前，版本儲存寫在建立成功之後，所以該次沒有留下新表，資料庫版本仍停在 5.29.14。

### 解決方式
- 表名改為 `local_tm_course_enrol_logs`（26 字）。安裝定義、升級、查詢與測試同步改名。
- 沿用升級編號 `2026111000`。資料表已存在就略過建立。不刪資料、不新增第二段會再撞上舊表名的升級。
- 版本仍是 **5.29.15** / `2026111000`。

### 預防準則
- 新增資料表先數名稱長度，必須 ≤ 28。這條已在本檔強制檢查清單。

---

## 2026-10-30 — 批改指派 Debug 修復併入審核場次保留分支

### 問題現象
5.29.9 測試包（PR #16）從 `main` 開出，沒有帶上 PR #15 的批改指派修復。指派成功後，`get_role_users()` 仍可能在 `redirect()` 前印出 debugging。

### 根因判斷
PR #15 只改 `notification_helper.php` 的 `$fields`。PR #16 的版本與資料庫升級是另一條線，不能用 5.29.8 的 `version.php` 蓋掉。

### 解決方式
- `collect_role_user_ids()` 的 `get_role_users()` `$fields` 改為 `u.id, u.firstname, u.lastname`。不傳 `$sort`，收件人仍只用 `u.id`。
- 申請日期、`removed=1`、唯讀拒絕，以及 `upgrade.php` 的 `2026102910` 欄位升級維持不變。無新增資料表欄位。
- version **5.29.10** / `2026103000`。高於 5.29.8 與 5.29.9，已裝任一版的站可再升級。

### 預防準則
- 合併未驗收分支時只取必要程式，不取較舊的 `version.php`。

---

## 2026-10-29 — 報名審核清單改申請日期，移除場次後保留申請並唯讀

### 問題現象
「報名與專屬開班審核」既有課程清單的「開始」顯示場次開始時間。管理員刪除場次時，`delete_session()` 會一併刪除該場次全部報名列，審核清單因此看不到申請。

### 根因判斷
報名是逐人一列（`local_tm_course_enrolments.timecreated` 為送出時間）。清單再依場次加總。日期欄原先取 `sessions.starttime`。刪除場次的 SQL 先刪報名再刪場次。

### 解決方式
- 清單欄改「申請日期」，值為該篩選狀態下最新的 `timecreated`；同一場次多人仍各計入待審／核准／拒絕人數。
- 仍有報名列的場次改為 `removed=1`，保留場次名稱與全部報名列，狀態不變。清單以灰色「場次已取消」標示。
- 已取消或場次列已不在時，核准、拒絕、取消報名、改狀態、改場次與其他寫入在後端拒絕。營運日曆與教室占用排除 `removed=1`。
- version **5.29.9** / `2026102910` 引入申請日期與 `sessions.removed`。2026-10-30 起與批改指派修復同包，版本為 **5.29.10** / `2026103000`。

### 預防準則
- 審核清單日期只讀報名 `timecreated`。有報名的場次不可硬刪場次列或報名列。

---

## 2026-10-21 — 專屬開班核准學員在既有課程報名審核顯示 0 人

### 問題現象
- 專屬開班申請核准、學員已核准且 Moodle 同步成功後，僅出現在「專屬開班審核」；同一場次「既有課程報名審核」顯示 0 人。
- 案例：Maintenance Training (TM25S)／2026/11/3 13:00／申請 #70／4 人。

### 根因判斷
- 舊 SPEC §55 分流：`admin/enrolments.php`（無 `from_resv`）與 `review_center.php` 既有區塊以 `reservation_initial_enrol = 0` 排除申請帶入學員。
- 報名列本身已存在且點名／`confirmed_count` 未排除；屬名單查詢範圍錯誤，非缺資料。

### 解決方式
- 既有課程報名審核改列全場次報名；`from_resv` 仍只列初審學員作申請追蹤。
- 來源標籤「專屬開班」；不複製報名列、無 DB schema 變更。
- version **5.29.7** / `2026102106`。

### 預防準則
- `reservation_initial_enrol` 只作來源標記與專屬審核追蹤篩選；正式名單／既有審核／統計不得排除。

---

## 2026-09-18 — 設備檢查：正常仍顯示備註；後台 textarea 一輸入就清空

### 問題現象
1. status「正常」仍顯示「備註（選填）」占版面。
2. 排除方法應為異常時的 checkbox checklist（程式已有，但與備註一併常駐／ⓘ 位置不符預期）。
3. 外單位支援被放在項目名旁常駐 ⓘ，非異常專屬。
4. 後台「設定檢查項目」textarea 已有匯入文字，一開始輸入整段消失。

### 根因判斷
1. `equipment_check_partial.php` 把 remark 放在 radio 旁，無條件渲染。
2. Checklist 已存在，但異常區未與 remark／ⓘ 統一收合。
3. ⓘ 綁在 `.tm-equip-item-name`，只要有 `external_support` 就顯示。
4. Placeholder（`equipment_check_item_resolution_hint`）內容幾乎等於官方 Excel 範例；再以 `innerHTML` 塞 textarea body。空值／綁定不穩時使用者把 placeholder 當 value，首字輸入像「整段被清掉」。另：multiline placeholder 不適合當 attribute。

### 解決方式
- 異常面板 `data-equip-abnormal-panel`：checklist + ⓘ + remark；JS 切換顯示、保留 DOM。
- 後台：`applyRowTextareaValues()` 設 `.value`；placeholder 改短提示；`escAttr` 處理換行。
- version **5.24.3**。

### 預防準則
- status 輔助 UI 只在 abnormal 展開；admin 多行欄位禁止用「像真資料」的 placeholder，value 用 DOM property。

---

## 2026-09-17 — 午休改 12:00–13:00；文案僅實際含午餐時顯示（A）

### 問題現象
- 午休判斷用單一 12:30 點，與產品規則「跨過 12:00–13:00」不完全一致。
- 前台實體場次一律顯示「備註：包含用餐時間 1 小時」，下午場也不該出現。

### 根因判斷
- `onsite_segment_lunch_hours()` 用 12:30 單點；`index.php` 對所有 onsite 塞 lunch_note。

### 解決方式
- 改為教學區間與 Asia/Taipei `[12:00, 13:00)` 重疊才 +1h（admin Auto 與專班 segment 共用）。
- `session_includes_lunch_note()`：僅當 `[starttime, endtime)` 涵蓋午餐時顯示備註。
- version **5.24.2**。

### 預防準則
- 午休只走 `onsite_segment_lunch_hours()` / `interval_overlaps_onsite_lunch()`；禁止寫死 +1h 或一律顯示 lunch note。

---

## 2026-09-17 — 下午場 Auto 仍多加 1 小時午休

### 問題現象
- 編輯場次 Auto：開始 13:30、課時 2.5h，結束被算成 17:00（計算後課時仍顯示 2.50）。
- 時段未跨中午，預期結束應為 16:00。

### 根因判斷
- `plan_onsite_course_segments()` 已用 `onsite_segment_lunch_hours()`（跨 12:30 才 +1h）。
- `calculate_session_times()`（`duration_calc.php`／後台編輯 Auto）仍硬編碼 `$lunchhours = 1.0`，下午場一律加午餐。

### 解決方式
- `calculate_session_times()` 最後一日段改呼叫 `onsite_segment_lunch_hours($cursor, $remaining)`。
- 補 PHPUnit：`tests/onsite_lunch_padding_test.php`；version **5.24.1**。

### 預防準則
- 實體午休 padding 只走 `onsite_segment_lunch_hours()`；禁止在 Auto 路徑再寫死 +1h。

---

## 2026-08-12 — 課程連動「先修課程預設」內容過多時整頁無法滾動

### 問題現象
- 課程連動設定開啟「先修課程預設」後，規則／成績條件一多，modal 超出視窗高度，版面無法滾動，底部儲存／取消按不到。

### 根因判斷
- `#tm-prerequisite-modal-backdrop` 使用固定全螢幕 overlay，panel 無 `max-height`／內部 `overflow`，內容撐高後無法捲動。

### 解決方式
- 僅改 `settings/course_mapping.php`：modal 改為 header 固定／body 可捲／footer 固定；開啟時鎖背景捲動。

### 預防準則
- 管理後台長表單 modal 一律限制 viewport 高度並讓中段可捲（可參考 Bento modal 結構）。

---

## 2026-08-12 — 同課程互斥把「已上過／已結束」場次也擋掉重報

### 問題現象
- 學員 5/22 Beginner's 已完成（名冊顯示已完成，報名列仍為已核准）；8/31 被駁回後再批次報 Beginner's →「同課程其他場次有有效報名」。
- 使用者預期：駁回可重報；過去已上完的場次不應擋新場次。

### 根因判斷
- `error_course_enrolment_conflict` 將同課程任何 pending／approved／waitlisted 都視為衝突，未排除 `endtime` 已過的場次。
- 已駁回本身不在 active 狀態內，真正擋住的是 **5/22 仍為 approved 的歷史場次**。

### 解決方式
- 自主報名與批次報名的同課程互斥改為：僅當另有 **尚未結束**（`s.endtime > time()`）的有效報名時才擋。

### 預防準則
- 同課程互斥 =「未來／進行中不可重複佔名額」，不是「一生只能上一門」。

---

## 2026-07-29 — 專屬開班視訊預排：期望開始時間被改掉／週末跳日變成 00:00

### 問題現象
1. 重新自動預排後，第二天開始時間變成 `00:00`（應維持申請的 `15:30`）。
2. 拖曳到教室已有場次的日期時，系統把開始時間改成 `17:00`（接在既有場次後），或未正確擋下衝突日。

### 根因判斷
1. 略過週末時把游標設成「隔日 00:00」而未帶回原時分（`plan_events.php` 的 `local_tm_course_next_weekday_ts`、以及 `session_manager::next_weekday_timestamp(..., false)`）。
2. 月曆拖曳使用 `findAvailableSlotSameDay`／接在衝突區間之後，違反「業務期望開始時間不可變更」。

### 解決方式
1. 週末／換日推進一律**保留原 clock time**。
2. 視訊預排放置改為「固定期望開始時間」：衝突或當日排不下 → **跳到下一個工作日、同一時分**；禁止同日改時。
3. 自動預排（`plan_events.php`）與 fallback（`calendar.php`）同步此規則。

### 預防準則
- 視訊專屬開班：**preferred start time is immutable**。
- Code review 搜尋 `findAvailableSlotSameDay`／`00:00:00` 跳日邏輯，確認不會改業務時分。

---

## 2026-07-29 — 專屬開班「學員數」與審核名單不一致（先修未在申請時過濾）

### 問題現象
- 申請時批次帶入學員，審核列表「學員數」>0，但專屬開班審核報名頁為 0／查無紀錄。
- 根因鏈：申請寫入 `resv_learner` 時不查先修；核准建班時 `batch_enrol_pending` 才擋先修，且 skipped 未回寫學員數。

### 解決方式（產品決策）
- 申請批次 summary／後端：依課程連動預設先修檢查（多課 AND）。
- 帳號不存在 → 不符合（原因：帳號不存在）；不自動建帳列入名單。
- 僅符合者寫入 `resv_learner` → 學員數與審核來源一致；全部不符合允許學員數 = 0。
- 舊已核准單不需清資料腳本。

### 預防準則
- 「學員數」定義 = `COUNT(resv_learner)`，且寫入前必須已通過與建班時相同語意的先修閘道（申請階段用課程預設規則）。

---

# Lesson Learned (local_tm_course) — 歷史條目（移植自 lesson-learned.md）

## 2026-07-27 — 又踩到表名 28 字元上限（第三次）＋ CHAR NOT NULL 空字串預設值

### 問題現象
- 上架「Equipment Check（上課準備事項設備檢查）」功能後，Moodle 執行升級時直接中斷：
  - `Invalid table name {local_tm_equipment_check_item}: name is too long. Limit is 28 chars.`
- 同一頁面上方還有一則非致命的警告（不會擋升級，但值得順手修掉）：
  - `XMLDB has detected one CHAR NOT NULL column (itemname) with '' (empty string) as DEFAULT value.`

### 根因判斷
- 新表 `local_tm_equipment_check_item` 長度 29 字元，超過 Moodle XMLDB 的 28 字元表名上限。
- 這個規則**在本文件裡已經記錄過兩次**（2026-04-21、2026-05-07），但這次新增資料表時又沒有先做長度預檢，第三次踩到同一個坑。
- 附帶的 `itemname` 欄位用了 `CHAR NOT NULL DEFAULT ''`，正是 2026-04-08 那條規則明確列為「不建議組合」的寫法，同樣是規範已寫下但實作時沒有落實檢查。

### 解決方式
1. 表名縮短並全域改名：`local_tm_equipment_check_item` → `local_tm_equip_check_item`（25 字元），同步修正：
   - `db/install.xml`（TABLE NAME、以及另一張表 `itemid` 欄位的 COMMENT 提及此表名之處）
   - `db/upgrade.php`（`table_exists()` / `new xmldb_table()`）
   - `classes/equipment_check_manager.php`（4 處 `get_records` / `delete_records` / `insert_record` / `get_records_select`）
- 由於原本的升級因為 `create_table()` 在產生 SQL 階段就丟例外，**未曾真正對 DB 下 SQL**，也還沒跑到 `upgrade_plugin_savepoint(true, 2026072401, ...)`，所以站台上記錄的外掛版本仍停留在更早的 savepoint。這種情況**不需要另外調升版本號**，只要修正 `db/upgrade.php` 內同一個版本區塊的程式碼，使用者重新安裝／升級時會自動重跑同一段升級邏輯。
2. 順手修正 `itemname` 欄位：拿掉 `NOTNULL="true" DEFAULT=""` 組合，改成 `NOTNULL="false"`（不給預設值），`install.xml` 與 `upgrade.php` 同步調整，避免升級頁再跳出 XMLDB 警告。

### 未來如何避免（本規則已第三次重申，必須真正落實成檢查清單，不能只停留在文件）
- **任何新增資料表，在寫 `install.xml` / `upgrade.php` 之前，先手動數一次字元數，確認 `<= 28`。** 這次之後建議寫一個小工具/一行指令，在打包前對 `install.xml` 裡所有 `TABLE NAME="..."` 做長度掃描，一旦有超過 28 就直接拒絕打包：
  ```powershell
  $content = Get-Content local_tm_course\db\install.xml -Raw
  [regex]::Matches($content, 'TABLE NAME="([^"]+)"') | ForEach-Object {
      $n = $_.Groups[1].Value
      if ($n.Length -gt 28) { Write-Output "TOO LONG ($($n.Length)): $n" }
  }
  ```
- **任何新增 CHAR 欄位，禁止 `NOTNULL + DEFAULT=""` 組合**；沒有有意義預設值就設成可空（`NOTNULL="false"`，不寫 DEFAULT）。
- 升級中途因 XMLDB coding error 失敗時，先確認「該版本的 savepoint 是否真的寫入」，若沒有寫入（通常錯誤發生在 savepoint 呼叫之前），修正程式碼後**不必**調整版號，直接讓使用者重新安裝/升級即可重跑同一段邏輯；只有當該版本的 savepoint 已經成功記錄、但邏輯仍有缺陷時，才需要開新版號 + 新的升級區塊來補救既有站台。

---

## 2026-07-27 — Windows 打包 zip 上傳 Moodle 出現「無法偵測到外掛類型」

### 問題現象
- 在 Windows 本機用 PowerShell 把 `local_tm_course` 資料夾打包成 `.zip` 後，上傳到 Moodle「安裝外掛」頁面，直接被拒絕並顯示：
  - `無法偵測到外掛類型`（Sorry, the type of the plugin could not be detected automatically.）
- 之前用同一台電腦、同樣流程打包過（例如 `local_tm_course_20260716.zip`）都正常，這次卻突然失敗，一開始誤以為是本次程式改動（新增資料表/新檔案）造成的。

### 根因判斷
- 用 `Get-ChildItem` / .NET `System.IO.Compression` 直接比對兩個 zip 內部檔案路徑分隔符，發現：
  - 舊的、能正常安裝的 zip：內部路徑一律是正斜線，例如 `local_tm_course/admin/attendance.php`。
  - 這次失敗的 zip：內部路徑卻是反斜線，例如 `local_tm_course\admin\class_prep.php`。
- **ZIP 格式規範（APPNOTE.TXT）規定內部路徑必須用 `/`。** Windows PowerShell 5.1（Desktop 版 .NET Framework）內建的 `Compress-Archive`，以及直接呼叫 `[System.IO.Compression.ZipFile]::CreateFromDirectory(...)`，兩者在這台機器上都會用 OS 的路徑分隔符（Windows 是 `\`）當作壓縮檔內的條目名稱，而不是強制轉成 `/`。這是 .NET Framework 版 `System.IO.Compression` 的已知落差（.NET Core 版已修正，但 Windows PowerShell 5.1 走的是 Framework 版）。
- Moodle 的外掛安裝器（`tool_installaddon`）用 PHP 的 `ZipArchive` 解析壓縮檔內的目錄結構，來找出唯一的根目錄、讀取裡面的 `version.php` 判斷 `$plugin->component`（進而判斷外掛類型 local/mod/block/...）。條目名稱裡的 `\` 不會被當成目錄分隔符，導致 PHP 端把整包內容看成一堆「檔名裡帶反斜線的檔案」而不是巢狀資料夾，找不到 `version.php`，於是回報「無法偵測到外掛類型」。
- 結論：**這不是程式碼或資料庫改動的問題，是本機打包工具在這台機器上的行為問題。**

### 解決方式
1. 改用 Windows 內建的 `tar.exe`（bsdtar／libarchive，非 .NET 實作）建立 zip，其產生的內部路徑一律使用 `/`：
   ```powershell
   tar.exe -a -c -f local_tm_course.zip -C "<專案根目錄>" local_tm_course
   ```
2. 打包完成後一律做「zip 內部路徑分隔符檢查」，確認沒有任何條目含 `\`：
   ```powershell
   Add-Type -AssemblyName System.IO.Compression.FileSystem
   $zip = [System.IO.Compression.ZipFile]::OpenRead("local_tm_course.zip")
   ($zip.Entries | Where-Object { $_.FullName -match '\\' }).Count   # 必須是 0
   $zip.Dispose()
   ```
3. 同時確認 zip 內只有單一根目錄（例如 `local_tm_course`），且關鍵檔案（`version.php`、`db/install.xml` 等）都存在於預期路徑。

### 未來如何避免（強制規則）
- **禁止**在 Windows PowerShell 上用 `Compress-Archive` 或直接呼叫 `[System.IO.Compression.ZipFile]::CreateFromDirectory` 打包要上傳 Moodle 的外掛 zip；一律改用 `tar.exe -a -c -f <輸出>.zip -C <上層目錄> <外掛資料夾名稱>`。
- 每次打包完成、上傳前，先跑上面的「反斜線檢查」腳本，確認 0 筆含 `\` 的條目，再交付/上傳。
- 若未來又看到「無法偵測到外掛類型」、「Sorry, the type of the plugin could not be detected automatically」，第一個檢查方向是**打包工具/zip 內部路徑格式**，不是程式碼或資料庫升級邏輯。

---

## 2026-05-12 — AJAX endpoint 缺 `$PAGE->set_context()` 造成 format_string() 噴錯

### 問題現象
- 視訊「專屬開班預約」設定「每日最多上課時數 = 4」後，月曆顯示的 block 仍為單段 8 小時（未切分）。
- 表單預覽（前端 JS 試算）顯示正確：`8h → 2 天 × 4.00h`，但 plan API 出來的事件沒切。
- 直接打開 `plan_events.php?id=...&sesskey=...` 的 response 看到：
  - `error: $PAGE->context was not set. You may have forgotten to call require_login() or $PAGE->set_context()`
  - stacktrace 指向 `format_string()` 呼叫。

### 根因判斷
- `plan_events.php` 是 `AJAX_SCRIPT` 端點，只呼叫 `require_login()` 但**沒有**呼叫 `$PAGE->set_context()`。
- 一旦該檔內部用到 `format_string()`（或任何依賴 `$PAGE->context` 的 helper），就會直接拋 `coding_exception`。
- 前端 `fetch().then(res.json())` 把錯誤 JSON 當資料 parse，發現沒有 `events` 欄位就**靜默 fallback** 到月曆頁的 `$fallbackevents`（前端備援預排）。
- 而備援 fallback 當初並沒有接 `forceddailyhours`，所以使用者看到的就是「設定切分被吃掉、顯示原本不切分的結果」這個假象。

### 解決方式
1. `plan_events.php`：`require_login()` 之後立刻 `$PAGE->set_context($context);`。
2. `calendar.php`：把 fallback 用的 `$buildonlineavgblocks` closure 也加上 `$forceddailyhours` 參數，並從 `reservation->online_daily_hours_limit` 帶入。即使未來 AJAX 端點再壞，月曆 fallback 也會做出正確切分。
3. 暫時在 plan API 的 JSON 加 `debug` 欄位用來確認 DB 端值是否正確（驗證後即刻移除，不留到正式版）。

### 開發規範（必遵守）
- **任何**新增的 `AJAX_SCRIPT` 端點，`require_login()` 之後**必須**立刻 `$PAGE->set_context($context);`，否則只要呼叫到 `format_string()` / `format_text()` / 任何 `$OUTPUT-*` 介面，就會直接爆 500/coding error。
- AJAX 端點 + 前端 fallback 是**兩條獨立路徑**，新增邏輯時兩邊都要寫，否則一旦 AJAX 掛了會以「靜默回退舊行為」的形式騙過工程師。
- 對任何「設定有效但功能沒生效」的回報，第一個檢查的不是業務邏輯，而是「對應 AJAX 端點是否真的回傳正常 JSON」。

---

## 2026-04-07 — 升級成功後的變更邊界控管

### 事實紀錄
- 本次外掛升級已驗證成功。

### 風險提醒
- 問題修復期間若順手修改「需求未提及」或「與本次 issue 無關」的功能，容易引入非預期回歸，造成後續除錯成本上升。

### 開發規範（必遵守）
- 僅修改本次需求明確涵蓋的功能與檔案範圍。
- 未被需求提及或與當前問題不相干的功能、文案、邏輯、資料結構，不得任意更動。
- 如確有必要擴大修改範圍，需先在需求/PR 說明中明確註記「原因、影響面、回滾方式」。

---

## 2026-04-02 — Session time-conflict check: SQL LIMIT 重複導致語法錯誤

### 問題現象
- 新增/編輯場次時，出現類似：
  - `You have an error in your SQL syntax... near 'LIMIT 0, 1' ... SELECT ... LIMIT 1 LIMIT 0, 1`

### 根因判斷
- `record_exists_sql()` 本身會包裝 `LIMIT 0, 1`。
- 我們在自建 SQL 內又手動加入 `LIMIT 1`，導致 SQL 變成 `LIMIT 1 LIMIT 0, 1`。

### 解決方式
- 移除衝突檢查 SQL 中的手動 `LIMIT 1`。
- 讓 `record_exists_sql()` 單獨負責 limit。

### 未來如何避免
- 使用 Moodle 的 `$DB->record_exists_sql($sql, ...)` 時，SQL 內不要自加 `LIMIT`。

---

## 2026-04-02 — Session time-conflict message 顯示 key（未翻譯字串）

### 問題現象
- 新增場次出現僅顯示：
  - `local_tm_course/error_classroom_time_conflict`

### 根因判斷
- 觸發了 `moodle_exception('error_classroom_time_conflict', 'local_tm_course')`，
- 但 Moodle 實際顯示時找不到對應翻譯字串（通常是 ZIP 內 lang 檔未生效/快取未更新/語系未正確載入）。

### 解決方式
- 補齊所有語系檔的 key：`error_classroom_time_conflict`。
- 為了強制 Moodle 重新走升級流程並重新載入外掛檔案：
  - `version.php` 版本號增加（2026040217）
  - `db/upgrade.php` 新增對應 savepoint（2026040217）
- 測試時同時建議清除快取（至少 purge caches）。

### 未來如何避免
- 新增 `moodle_exception` key 時，務必同時：
  1. 把 key 加到所有目標語系檔
  2. bump `version.php` +（必要時）在 `db/upgrade.php` 加 savepoint，確保測試站真的載入更新
  3. 出現 key 顯示時優先做 cache purge，並確認測試站使用的語系是否對應到你有更新的 lang

---

## 2026-04-02 — Approval mode 前後端脫鉤：按鈕/狀態被硬編碼

### 問題現象
- `approval_mode`（手動/自動）由後端場次設定提供，但學員端 UI（例如按鈕文字與狀態標籤）曾出現硬編碼預設行為，導致：
  - 手動模式仍顯示「立即報名」
  - 狀態標籤使用硬寫英文（如 Pending Review / Rejected），未完全由後端狀態 + 語系字串驅動

### 根因判斷
- 前端渲染邏輯未把後端的 `approval_mode` 與 enrolment 狀態做「對應映射」，而是以硬編碼字串/預設文字顯示。

### 解決方式
- 強制 UI 完全由後端配置字段驅動：
  - `local_tm_course/index.php`
    - 按鈕文字：依 `$s->approval_mode` 切換
      - Manual：顯示「申請報名」
      - Automatic：顯示「立即報名」
    - 狀態標籤：改用 `get_string('enrol_*')` 對應 `enrolment.status`，移除硬編碼英文

### 未來如何避免（核心準則）
- 「前端 UI 狀態必須完全由後端配置欄位驅動，禁止硬編碼預設行為。」
- 每當新增/調整後端配置項（例如 `approval_mode`），在前端必須同步完成完整 mapping 檢查（按鈕文字、提交行為後的狀態呈現、badge/標籤內容）。

---

## 全域維運規定（文件同步）

- 每當開發新的模組/頁面/流程（包含新增入口 URL）時，必須自動評估是否需要更新 [`links.md`](../links.md)。
- 若新模組提供可操作入口（一般使用者或管理者），必須在 `links.md` 新增對應連結與使用角色分類。
- 每當未來發生新的 issue，必須在 [`BUGFIX_LOG.md`](BUGFIX_LOG.md) 新增一條，至少包含：
  1. 問題現象
  2. 根因判斷
  3. 解決方式
  4. 預防準則（下次如何避免）
- 需求與決策寫入 [`FEATURE_LOG.md`](FEATURE_LOG.md)；規格變更寫入 [`SPEC.md`](SPEC.md)。
- 開發／修 bug／驗收後的 Git／PR／Push 步驟見 [`DEV_WORKFLOW.md`](DEV_WORKFLOW.md)。

---

## 2026-04-02 — 報名互斥與手動審核流程異常（邏輯脫鉤）

### 問題現象
- 學員報名某場次後，其他場次被前端直接顯示為「已額滿」，而不是保留報名按鈕並在提交時提示互斥原因。
- 手動審核模式下，學員送出後仍被自動核准。
- 場次管理缺少「同日同教室」防呆提示。

### 根因判斷
- 前端把「同課程互斥」硬套成 UI 隱藏/滿額狀態，與真實容量條件混在一起。
- `approval_mode` 比較使用嚴格型別比較（`===`）時，DB 回值型別不一致導致判斷失效。
- 先前僅做時間區段衝突，缺少「同日同教室」的業務規則檢查。

### 解決方式
- 同課程互斥：前端保留報名按鈕，改由後端防呆拋錯並回傳「已報名日期」提示。
- 手動審核：`approval_mode` 先轉 `(int)` 再判斷，確保 manual 進入待審核。
- 新增同日同教室檢查，儲存場次時若同日同教室已有場次直接阻擋。
- 管理端補上手動核准時的桌次分配欄位與後端桌次容量檢查。

### 未來如何避免
- 互斥規則與容量規則分離：互斥不可用「已額滿」假象表示。
- 所有 DB 設定值在業務判斷前先做型別正規化（例如 `(int)`）。
- 新增審核流程時，必做端到端驗證（學員提交狀態、管理端核准操作、桌次顯示同步）。

---

## 2026-04-07 — 取消報名按鈕缺乏防呆，易誤觸造成不可逆狀態變更

### 問題現象
- 學員端原本按下「取消報名」會直接送出。
- 雖有簡單 confirm，但沒有結構化原因收集，且誤觸成本高。

### 根因判斷
- 取消流程未採用「二階段確認 + 必填理由」模式。
- 前後端對取消原因沒有資料欄位與驗證規範。

### 解決方式
- 前端改為 Modal 流程：先選擇取消原因，再執行提交。
- 原因為單選必填；選「其他」時文字輸入必填。
- 後端新增驗證，避免繞過前端直接送空值。
- 資料表新增欄位儲存取消原因：`cancel_reason_code`, `cancel_reason_text`。

### 未來如何避免
- 對「取消、刪除、拒絕、關閉」等不可逆或破壞性操作，預設必須有二次確認。
- 若屬使用者主動取消流程，應要求最少一個可統計的原因欄位。
- PR 檢查清單加入一條：`destructive action requires confirmation + server-side validation`。

---

## 2026-04-08 — 審核核准後分組未必同步、zh_tw 字串覆蓋不完整

### 問題現象
- 管理者核准報名後，部分情境下學員沒有被自動加入該場次既有分組。
- 畫面仍出現英文文案，表示 `zh_tw` 沒有完整覆蓋語言 key，系統回退到 `en`。

### 根因判斷
- 核准流程雖有 `add_to_group()`，但當場次 `groupid` 尚未建立時會直接跳過，缺乏「先確保資源存在」步驟。
- `lang/zh_tw/local_tm_course.php` 先前僅是部分覆寫，非完整語言包，導致未定義 key 自動回退英文。

### 解決方式
- 在核准流程（含自動核准分支）先呼叫 `attendance_manager::setup_session()`，確保分組資源存在，再執行 `add_to_group()`。
- 補齊 `zh_tw` 全量字串鍵，對齊英文語言包 key，移除介面英文回退。

### 未來如何避免
- 所有「核准後要同步資源」的流程都應採用「先 ensure，再 sync」模式，避免依賴先前狀態。
- 每次新增語言 key 必須同步盤點目標語系覆蓋率，避免只補部分 key 造成 UI 混語系。

---

## 2026-04-08 — XMLDB CHAR 欄位以空字串作為預設值，導致升級警告

### 問題現象
- 外掛升級（資料庫更新）後出現 XMLDB debugging 訊息：
  - `CHAR NOT NULL column (...) with '' as DEFAULT value`
- 升級流程仍可完成，但會在管理端顯示警告訊息，增加維運判讀成本。

### 根因判斷
- 在 `local_tm_course_perm_rule` 的欄位定義中，`ruletype` 與 `pattern` 使用了：
  - `TYPE=char`
  - `NOTNULL=true`
  - `DEFAULT=''`
- Moodle XMLDB 對此組合會視為不建議，並在升級時自動改寫為 DB 可接受值，同時拋出 debugging 提示。

### 解決方式
- 修正 `install.xml`：
  - 將 `ruletype`、`pattern` 改為可空（`NOTNULL=false`），且不使用空字串預設值。
- 修正 `upgrade.php`：
  - 建表路徑移除 `''` 預設。
  - 新增 upgrade step（2026040801），對既有站台調整欄位 notnull/default，避免後續再出現同警告。
- 版本號同步提升至 `2026040801`。

### 未來如何避免
- 設計 `CHAR/VARCHAR` 欄位時，避免 `NOT NULL + DEFAULT ''` 這種容易觸發 XMLDB 警告的組合。
- 欄位若無明確「業務上有意義」的預設值，優先採用可空並由應用層驗證必填。
- 每次新增資料表/欄位後，務必在測試環境實跑一次升級流程，檢查是否有 XMLDB debugging 訊息。

---

## 2026-04-08 — 通知發送觸發 email processor debugging（Error calling message processor email）

### 問題現象
- 管理者核准/拒絕後，頁面會出現：
  - `Error calling message processor email`
- 業務流程本身可繼續，審核狀態仍正常更新。

### 根因判斷
- M5 通知透過 `message_send()` 發送時，站台 email processor 端（寄件設定或收件條件）出現錯誤，導致 Moodle 印出 debugging 訊息。
- 原先使用當前登入者作為 `userfrom`，不同站台設定下穩定性較差。

### 解決方式
- 通知 helper 改為：
  - `userfrom` 一律使用 `core_user::get_noreply_user()`。
  - `userto` 改為完整 user object，並在通知物件中設定 `emailstop=1`，避免觸發 email processor 失敗噪音，同時保留 Moodle 站內通知能力。
  - `message_send()` 加入 try/catch，確保通知異常不阻斷審核主流程。

### 未來如何避免
- 新增通知功能時，先確認測試站 SMTP / message processor 設定是否完整。
- 對關鍵業務流程（核准、拒絕、報名）中的通知發送採「失敗不阻斷主流程」策略。
- 發送方優先使用系統 no-reply 帳號，避免使用者個人資料不完整造成處理器錯誤。

---

## 2026-04-09 — 課程連動預設課時「有存成功但頁面回顯舊值」

### 問題現象
- 在 `課程連動設定` 修改某門課的 `預設課時` 並儲存後，重新進入頁面仍顯示上一次數值，造成誤判為「沒存進 DB」。

### 根因判斷
- `settings/course_mapping.php` 的分類遞迴渲染 closure 未帶入 `$duration_by_course`，UI 回顯時取不到最新映射值，退回預設顯示。

### 解決方式
- 修正 closure `use (...)`，將 `$duration_by_course` 明確納入渲染作用域，確保每個 course row 顯示正確已儲存值。

### 未來如何避免
- PHP closure 內若需使用外層資料來源，必須在 code review 檢查 `use (...)` 是否完整。
- 對「設定儲存頁」新增最小驗證清單：`儲存成功提示`、`重新載入後回顯值一致`、`跨分類/遞迴列同樣一致`。

---

## 2026-04-09 — Auto 跨日情境下課時與時間顯示容易誤讀

### 問題現象
- 實體 Auto 場次跨日時，管理者容易看到「課時」與「起迄時間」感覺矛盾（例如課時 8h，但起訖跨日）。

### 根因判斷
- 需求上同時存在兩種時間概念：
  - `教學時數`（課程預設時數）
  - `日曆跨度`（包含午餐 + 跨日切分造成的實際起迄）
- 若 UI 未明示，使用者會把兩者視為同一指標而產生誤解。

### 解決方式
- 前台卡片在實體課時數下方加註：`備註：包含用餐時間 1 小時`。
- 跨日時段改顯示含日期的起訖格式，避免只看 `09:30 - 11:30` 造成同日誤判。

### 未來如何避免
- 涉及「教學時數 vs 日曆跨度」的場景，需求與 UI 必須同時定義術語與顯示規則。
- PR 驗收需包含跨日案例（start/end 跨天、前後台一致、文案提示是否可理解）。

---

## 2026-04-10 — 多外掛上架相依與打包層級不一致，導致 block 依賴檔案找不到

### 問題現象
- 上架 `tm_dashboard` 後出現 fatal：
  - `Failed opening required '/local/tm_course/classes/user_dashboard_helper.php'`
- 造成首頁區塊無法渲染。

### 根因判斷
- `block_tm_dashboard` 依賴 `local_tm_course`（helper 在 local plugin）。
- 部署時若先上 block、或 local plugin 實際目錄名稱/層級不符（例如不是 `local/tm_course`），就會找不到依賴檔案。
- 開發交付時缺少「打包哪一層」與「上架先後順序」的明確指示。

### 解決方式
- block 端增加依賴檢查與降級處理（避免直接 fatal）：
  - 優先找 `local/tm_course/classes/user_dashboard_helper.php`
  - 次要兼容找 `local/local_tm_course/classes/user_dashboard_helper.php`
  - 找不到時顯示可讀提示訊息。
- 版本號提升，確保站點升級時載入新保護邏輯。

### 未來如何避免（必做交付規範）
- 每次開發完成，回報中必須固定附上「部署指示」段落，至少包含：
  1. **打包對象與根層級**（zip 最外層資料夾名稱）
  2. **上架順序**（含相依關係）
  3. **升級後動作**（通知頁升級、清快取）
  4. **驗收清單**（上架後 2-3 個必驗項目）
- 涉及跨外掛依賴時，順序預設：
  - 先上被依賴外掛（例如 `local/tm_course`）
  - 再上依賴方外掛（例如 `blocks/tm_dashboard`）

---

## 2026-04-16 — `get_records_sql()` 首欄非唯一造成 Duplicate value notice

### 問題現象
- 月曆頁載入時出現：
  - `Duplicate value 'x' found in column 'classroomid'`

### 根因判斷
- Moodle `get_records_sql()` 會使用查詢結果「第一欄」作為回傳陣列 key。
- 原查詢第一欄誤用 `classroomid`（非唯一），導致重複 key notice。

### 解決方式
- 將查詢調整為第一欄固定使用唯一值（`id`），`classroomid` 保留為一般欄位。
- 同步修正 `reservation/calendar.php`、`reservation/plan_events.php` 相關查詢。

### 未來如何避免
- 所有 `get_records_sql()` 必加檢查：第一個 select 欄位必須為唯一鍵（通常 `id`）。
- code review 清單加入「Moodle DB API keying 規則」檢查項。

---

## 2026-04-16 — PHP Closure 作用域遺漏造成 `Function name must be a string`

### 問題現象
- 進入月曆直接報錯：
  - `Function name must be a string`
  - 並伴隨 `Undefined variable: nextweekdaystart`

### 根因判斷
- 匿名函式內呼叫外層 closure，未在 `use (...)` 中引入，變數在函式內不可見。

### 解決方式
- 補上 `use (&$nextweekdaystart)`（需要引用時使用 `&`），並重新驗證月曆載入流程。

### 未來如何避免
- 新增 closure 時，若內部需要外層變數，務必在 PR 檢查 `use (...)` 是否完整。
- 對關鍵頁面新增 smoke test：頁面可載入、按鈕可點擊、事件可拖曳。

---

## 2026-04-16 — FullCalendar `eventsSet` 內增刪事件造成 UI 卡死

### 問題現象
- 月曆載入後持續轉圈、按鈕無反應。

### 根因判斷
- 在 `eventsSet` callback 內呼叫會新增/刪除事件的函式，觸發 `eventsSet` 連鎖回呼，形成無限循環。

### 解決方式
- 移除 `eventsSet` 內的重建呼叫，改在 `events` 載入成功後以 `setTimeout(..., 0)` 單次觸發。

### 未來如何避免
- 禁止在 FullCalendar 的事件集合回呼中直接做 add/remove event。
- 若需重建 display-only 事件，改走「資料載入完成後單次重建」路徑。

---

## 2026-04-16 — 視覺展示事件誤參與衝突判斷，導致假衝突

### 問題現象
- 課程拖曳到看似可排的時段卻被阻擋（例如同日加總未超上限仍回彈）。

### 根因判斷
- `reservation_plan_group_display` 屬於視覺層事件，不應參與排程衝突；但先前未完整排除，造成 false positive。

### 解決方式
- 在 `collectDayClassroomIntervals`、`hasClassroomConflict`、`hasOverlapWithExcludes` 等判斷函式中統一排除 display-only event type。

### 未來如何避免
- 建立規則：`eventType=*_display` 一律不得參與業務邏輯運算。
- 新增拖曳回歸案例：同日接續、群組拖曳、display event 存在時仍可正確判斷。

---

## 2026-04-16 — 新增字串 key 未同步到伺服器，導致審核/追蹤頁出現 `[[key]]` 與 debug 訊息

### 問題現象
- 審核頁/追蹤明細頁出現：
  - `Invalid get_string() identifier: 'reservation_review_courses'`
  - `Invalid get_string() identifier: 'classroom'`
  - `Invalid get_string() identifier: 'label_end'`
- 畫面顯示 `[[reservation_review_courses]]`、`[[classroom]]` 等占位字串。

### 根因判斷
- 新增頁面直接使用 `get_string()`，但部署時語系檔可能未完全同步或快取尚未刷新。
- 一旦 key 缺失，Moodle 會在 debug 模式輸出錯誤並污染頁面。

### 解決方式
- 新頁面統一改為 `string_exists()` + fallback 文案策略。
- 針對高風險共用字串（如 `classroom`、`label_end`）同樣使用 fallback，避免單點缺字串炸頁。

### 未來如何避免
- 新增頁面上線前，先做「語系缺 key 模擬」測試（故意關閉新 key）確認頁面仍可用。
- 對關鍵流程頁（審核、追蹤、送出）預設採 fallback-safe 字串取得方式。

---

## 2026-04-16 — 表單 action 參數命名/型別不一致，造成「按鈕按了沒反應」

### 問題現象
- 客製審核頁按 `儲存備註/核准/駁回` 後僅重整或無明顯行為，狀態未更新（或看似未更新）。

### 根因判斷
- action 值使用自訂字串（如 `resv_note`）時，若參數清洗型別或判斷白名單不一致，可能導致分支不命中。

### 解決方式
- action 解析改為明確白名單判斷（`resv_note`/`resv_approve`/`resv_reject`）。
- 保留當前篩選參數回導，並在成功後顯示可見訊息，避免使用者誤判「沒作用」。

### 未來如何避免
- 所有多按鈕表單 action 必做：
  1. 白名單驗證
  2. 非法 action 顯式錯誤提示
  3. 成功訊息與狀態回顯

---

## 2026-04-16 — `Error calling message processor email` 干擾審核流程體驗

### 問題現象
- 核准/駁回後狀態實際已更新，但頁面跳出 email processor debug stack trace。

### 根因判斷
- 站點 message/email processor 設定不完整；`message_send()` 嘗試走 email 通道時觸發錯誤。

### 解決方式
- 審核通知改為站內通知優先，對接收者設 `emailstop=1`，避免 email processor 噪音。
- 保持「通知失敗不阻斷主流程」策略。

### 未來如何避免
- 通知相關功能預設採降級策略：
  - 先保證站內通知可達
  - email 通道視站台設定可用性啟用
- 核心業務流程永遠以資料更新成功為第一優先，通知為附加能力。

---

## 2026-04-16 — 升級前 `cURL Error 6` 容易被誤判為 DB 升級失敗

### 問題現象
- 升級頁顯示：
  - `cURL: Error 6 when calling https://download.moodle.org/api/...`

### 根因判斷
- Moodle 無法連線遠端插件資訊 API（DNS/網路問題），屬「遠端版本檢查」失敗，不是本地 DB migration 錯誤。

### 解決方式
- 可繼續執行本地升級；升級後再做功能回歸驗證。

### 未來如何避免
- 升級判斷規則要區分：
  - 遠端檢查錯誤（可繼續）
  - DB/XMLDB/SQL 錯誤（必須中止並修復）

---

## 2026-04-16 — 在 `before_standard_top_of_body_html` 使用 `$PAGE->requires` 會直接觸發 coding error

### 問題現象
- 首頁重整直接報錯：
  - `Cannot require a CSS file after <head> has been printed.`
- stack trace 指向 `local_tm_course_before_standard_top_of_body_html()` 內的 `$PAGE->requires->css(...)`。

### 根因判斷
- Moodle 的 `before_standard_top_of_body_html` hook 執行時機在 `<head>` 已輸出之後。
- 此時再呼叫 `$PAGE->requires->css/js` 會違反輸出時序，屬於硬性 coding error。

### 解決方式
- 在該 hook 中改用 `html_writer` 直接輸出 `<link>` / `<script src>`，並以前端延遲初始化（retry）方式等待 FullCalendar 可用。
- 嚴禁在此 hook 呼叫 `$PAGE->requires`。

### 未來如何避免
- 規則化：
  - `before_standard_html_head`：可以放 `$PAGE->requires` 或 head 資源。
  - `before_standard_top_of_body_html`：只輸出 HTML/inline script，不用 `$PAGE->requires`。
- 若有 JS/CSS 依賴，優先在一般頁面 controller（`$PAGE->set_*` 同區）載入。

---

## 2026-04-16 — Dashboard 設定頁新增字串 key，部署不同步時容易噴 `Invalid get_string()`

### 問題現象
- 升級可完成，但進入 `Dashboard顯示設定` 時出現大量：
  - `Invalid get_string() identifier: dashboard_role_user/sales/admin`
  - `Invalid get_string() identifier: setting_dashboard_role_heading`

### 根因判斷
- `settings.php` 直接呼叫新增 key 的 `get_string()`。
- 若伺服器語系檔（尤其 `lang/en`）未同步到同一版，或快取尚未刷新，就會在 admin settings load 時噴 debug。

### 解決方式
- `settings.php` 對 Dashboard 相關字串改採 `string_exists + fallback`（以 `$str()` 包裝）：
  - key 存在就用語系字串
  - key 缺失時顯示 fallback 文案，避免炸頁
- 部署後仍建議 `purge caches`。

### 未來如何避免
- 任何新增 admin setting 頁的 key，預設採 fallback-safe 取得方式。
- 發版自檢至少比對：
  1. `settings.php`
  2. `lang/en/local_tm_course.php`
  3. `lang/zh_tw/local_tm_course.php`
- 若三者不同步，優先修正檔案覆蓋，不要誤判為需重跑 DB 升級。

---

## 2026-04-21 — mod_attendance 整合：slot 對應、參數缺失與 acronym 長度限制

### 問題現象
- 外掛管理頁點「開啟 Moodle 出缺席點名頁」時，偶發：
  - `missingparam (sessionid)` 或 `missingparam (grouptype)`。
- 外掛頁面點「出席/缺席」後，本地狀態有更新，但課程 attendance 頁看不到勾選。
- 點名動作後頁面被 debug 輸出打斷，自動 redirect 失效（需按「繼續」）。
- 建立預設狀態時出現：
  - `Data too long for column 'acronym'`（不同站點欄位長度限制不一致）。

### 根因判斷
- `take.php` 連結參數不完整（未帶 `sessionid` 或 `grouptype`）。
- 同日多時段/多活動情境下，slot 或 activity 對應不夠精準，可能寫到錯目標。
- 使用 `debugging()` 直接輸出訊息，會破壞 Moodle redirect。
- `attendance_statuses.acronym` 在不同環境長度限制不同，完整字串（如 `Present`）可能超長。

### 解決方式
- 管理頁連結補齊 `id + sessionid + grouptype=0`。
- 點名前強制 `setup_session()`，並在同步時採：
  - 同 activity + 同日 + 同場次名稱優先找 slot。
  - 找不到則回查/重建 slot 後再寫入。
- 移除會污染畫面的 `debugging()`，改 `error_log()` 保留可追蹤性。
- 預設狀態建立採「description 保留 Present/Late/Absent 語意，acronym 依欄位限制安全降級」策略。

### 未來如何避免
- 所有整合到 core/mod 頁面的外連 URL，必做必填參數盤點（含語言切換情境）。
- 任何「同日可多時段」模組，DB 寫入鍵不得只靠日期，需加入可辨識場次的第二鍵（如 description/session key）。
- 關鍵操作流程（核准、點名、提交）禁止直接把 debug 輸出到頁面，避免中斷 redirect。
- 跨站部署需預設欄位長度差異，字串寫入策略要有 fallback（尤其第三方外掛資料表）。

---

## 2026-04-21 — Moodle XMLDB 表名長度上限（28）未先檢查，導致升級中斷

### 問題現象
- 升級時直接中斷並報錯：
  - `Invalid table name ... name is too long. Limit is 28 chars.`
- 錯誤發生於 `db/upgrade.php` 的 `create_table()` 階段，屬於硬性 coding error。

### 根因判斷
- 新增資料表時使用了過長名稱（`local_tm_course_check_questions`、`local_tm_course_resv_check_files`），超過 Moodle XMLDB 允許的 28 字元限制。
- 開發時未執行「DB 命名規則預檢」，導致問題到升級階段才暴露。

### 解決方式
- 將新表改為短表名並同步全域引用：
  - `local_tm_course_vq_q`
  - `local_tm_course_vq_file`
- 升級版號提升，確保修正後流程可重新執行。

### 未來如何避免（強制規則）
- **任何新增資料表/索引/欄位命名，實作前必做長度檢查**（特別是 table name <= 28）。
- 開發流程新增固定 Gate：`命名規範檢查 -> install.xml/upgrade.php 審核 -> 語法/升級測試`，任一未通過不得交付。
- 每次開始新需求前，先逐條檢查 `BUGFIX_LOG.md` 的既有規則，若有衝突必須先調整設計再動工。

---

## 2026-04-22 — `get_records_sql()` 與多筆附件列：第一欄非唯一導致除錯訊息與資料遺漏

### 問題現象
- 審核列表頁出現：`Duplicate value '54' found in column 'reservationid'`。
- 管理端看似只能看到「第一張」附件（其餘列被同一 key 覆蓋或未完整載入）。

### 根因判斷
- `get_records_sql()` 會以查詢結果**第一欄**作為回傳陣列的 key。
- 驗證附件查詢第一欄使用 `reservationid`，同一申請有多筆檔案列時 key 重複，觸發 debugging 並造成資料列丟失。

### 解決方式
- 改為 `get_recordset_sql()` 逐筆處理，或將第一欄改為唯一值（例如 `f.id`）；本次採用 recordset 載入後再組陣列。
- 另新增獨立「課前資料檢核」頁供管理員檢視全部附件（圖片內嵌、文件下載）。

### 未來如何避免
- 任何可能「一鍵多列」的 SQL，若使用 `get_records*`，第一欄必須唯一；否則一律用 `get_recordset_sql()` 或 `get_records_menu` 等適合 API。

---

## 2026-04-22 — 新增檔案上傳頁時的 Moodle 相容性與初始化時序問題

### 問題現象
- 檢核頁先後出現：
  - `Failed opening required .../lib/form/filelib.php`
  - `Class 'form_filemanager' not found`
  - `$PAGE->context was not set`（由 `format_string()` 觸發）
- 導致頁面顯示亂碼、redirect 中斷。

### 根因判斷
- 使用了錯誤的 core include 路徑與不相容 class（不同 Moodle 版本可用性不一）。
- 在 `$PAGE->set_context()` 之前先呼叫 `format_string()`，觸發 page context 未初始化。

### 解決方式
- 檢核上傳改採相容性較高的標準 file input + File API 儲存流程。
- 任何 `format_string()` 之前，先完成 `$PAGE->set_context()/set_url()` 初始化。

### 未來如何避免
- 新增頁面需先跑「初始化順序」檢查：
  1. `require_login()`
  2. `$PAGE->set_context()`
  3. 才允許呼叫 `format_string()` 等依賴 page context 的函式
- 新增檔案上傳 UI 時，優先使用跨版本穩定方案，避免依賴特定 class renderer。

---

## 2026-04-22 — 客製審核備註在狀態變更時被空值覆蓋

### 問題現象
- 管理員先前已填的審核備註，在核准/駁回操作後可能消失。
- 業務端追蹤明細看不到預期備註。

### 根因判斷
- 核准/駁回分支直接以當次輸入覆寫 `manager_note`，空輸入導致舊值被清空。
- 已核准/已駁回狀態缺少備註再編輯入口。

### 解決方式
- 狀態變更時若本次備註為空，保留既有 `manager_note`。
- 管理端在非 pending 狀態仍提供「備註編輯 + 儲存」。
- 業務端明細固定顯示 `審核備註` 欄位（空值顯示 `—`）。

### 未來如何避免
- 任何「狀態流轉 + 備註」資料欄位都要採「空值不覆蓋既有資料」預設策略（除非需求明確要求可清空）。
- 重要審核欄位需同時驗證：
  - pending -> approved/rejected 不遺失
  - approved/rejected 可再編輯
  - 申請端可正確回顯。

---

## 2026-05-07 — 新增資料表再次踩到命名長度上限（重複失誤）

### 問題現象
- 升級時發生：
  - `Invalid table name ... name is too long. Limit is 28 chars.`
- 造成管理端升級流程中斷，需緊急修表名並重跑升級。

### 根因判斷
- 雖然文件已有規範，但實作新表時未先做「表名 <= 28 字元」預檢，屬流程未落實。

### 解決方式
- 將過長表名 `local_tm_course_perm_att_rule` 改為 `local_tm_perm_att_rule`。
- 同步修正 `install.xml` / `upgrade.php` / 程式引用，確保升級可通過。

### 未來如何避免（強制 pre-flight，每次 DB 變更都要跑）
- 在開始任何 DB 變更（新增表、欄位、索引）前，**先跑這 5 點檢查**：
  1. 表名長度 <= 28（Moodle XMLDB 限制）
  2. 索引名長度與可讀性檢查
  3. `install.xml` 與 `db/upgrade.php` 命名一致
  4. 新舊升級路徑都可執行（全新安裝 / 舊版升級）
  5. 版本號與 savepoint 對齊
- 若任何一點未通過，禁止交付。

---

## 2026-04-27 — Moodle Admin tree 重複註冊（Duplicate admin page name）

### 問題現象
- 將 admin 選單抽成單一來源並在 `settings.php` 迴圈註冊時，曾出現 `Duplicate admin page name`，甚至連鎖影響 core 管理頁初始化。

### 根因判斷
- Moodle admin tree 初始化對「重複 `$ADMIN->add`」非常敏感；迴圈或條件分支稍有不慎就會重複註冊同一 page name。

### 解決方式
- `settings.php` 採 `$ADMIN->locate(...)` 等方式做**防重複註冊**保護。
- 優先使用顯式、可追蹤的 `$ADMIN->add(...)` 寫法，降低副作用。

### 未來如何避免
- 新增 admin 子頁前，先搜尋是否已有同名 node；合併設定頁時以「單次註冊 + locate 重用」為預設模式。

---

## 2026-04-27 — 導航 hook 內 `get_string()` 缺 key 導致全站關鍵頁初始化失敗

### 問題現象
- 新增導覽字串（例如 `nav_my_records`）後，主機語系檔未同步即出現 `Invalid get_string()`，首頁或管理頁無法正常載入。

### 根因判斷
- `extend_navigation` 等 hook 在每次請求早期執行；此處 `get_string()` 失敗會直接中斷導覽樹建立。

### 解決方式
- 導覽與關鍵頁標題改採 `string_exists()` + fallback 文案。
- 新增關鍵字串時至少同步 `lang/zh_tw` 與 `lang/en`，並保留 runtime fallback 作為部署空窗保險。

### 未來如何避免
- 任何會在 navigation hook 顯示的字串，預設走 fallback-safe；發版檢查清單含「故意刪除新 key 仍不炸頁」。

---

## 2026-04-27 — customcert：同課程多筆 issue 不可假設唯一

### 問題現象
- 同課程、同使用者可能有多筆已核發證書；使用 `get_record_sql()` 時拋出 `more than one record found`。

### 根因判斷
- 證書資料在實務上常有重發、多活動來源或歷史資料，**唯一鍵假設不成立**。

### 解決方式
- 單筆場景改 `get_records_sql(..., 0, 1)` 取最新一筆（或明確 `ORDER BY` + limit）。
- 清單場景提供全量查詢（例如依使用者列出 `customcert_issues`）。

### 未來如何避免
- 凡第三方模組「一對多」資料，禁用 `get_record*` 除非 SQL 保證唯一；code review 標註「證書 = course-level 多筆可能」。

---

## 2026-04-27 — 證書 UI 與業務語意不一致（場次列顯示下載）

### 問題現象
- 證書為課程層級成就，若放在「場次／報名」列，使用者易誤解為「該場次通過才可下載」，甚至出現「場次駁回卻仍可下載」的矛盾感受。

### 根因判斷
- UI 未反映資料模型（course-level vs session-level）。

### 解決方式
- `my_records.php` 獨立「證書清單」區塊；課程紀錄／報名紀錄與證書下載解耦。
- 搜尋頁證書欄位維持「有 issue 才顯示按鈕」，必要時走 `certificate_download.php` 代理權限。

### 未來如何避免
- 新列表欄位先問：資料主體是誰（user×course×session）？再決定欄位放置區塊，避免跨層級綁死。

---

## 2026-04-27 — Boost 左側導覽可見性：業務找不到「搜尋紀錄」入口

### 問題現象
- 部分站台僅管理員可見左側「管理」區塊；業務帳號左欄沒有預期選單，回報找不到搜尋／營運功能。

### 根因判斷
- 站台主題與角色導覽設定不一，**不可假設**所有登入者都看到同一套左側節點。

### 解決方式
- 業務常用入口改放在首頁 Dashboard 按鈕（具 `user_can_batch_enrol()` 時顯示「搜尋紀錄」）；`search.php` 權限邏輯與後端一致。
- 左側保留全員「我的上課與報名紀錄」等低爭議入口。

### 未來如何避免
- 角色專屬能力預設放在「首頁可見區」或明確 URL 說明文件；左欄僅作輔助，不作唯一入口。

---

## 2026-05-12 — 課前資料檢核：後端誤擋送出、管理端看不到缺檔、業務端審核狀態看似未更新

### 問題現象（使用者回報彙整）
1. **規格要求「可先略過、後續補件」**，但送出第 3 步時被後端擋下，必須當下傳齊必填檔才能進審核。
2. 管理端檢核頁只列出已有檔案的題目，**缺檔題目完全不顯示**，無法掌握「業務還缺什麼」。
3. 管理員已按「未通過／通過」，業務在追蹤明細仍看到「待審核」或舊畫面，懷疑寫入失敗。

### 根因判斷
1. `verification.php` 誤把 `validate_required_uploaded()` 當成送出門檻，與 §35「不阻擋申請」規格衝突。
2. `reservation_verification_review.php` 以 `vq_file` 反查為主，沒有檔案的題目不進渲染迴圈。
3. 多數為 **瀏覽器快取／bfcache／同分頁未重新整理**：DB 已寫入 `review_status`，但業務頁仍是進入審核前載入的快照；另需區分「管理員其實未成功存到該題」（silent fail 或誤觸別題）。

### 解決方式
1. **後端**：移除送出時以「必填檔案齊全」阻擋；一律寫入已選檔、`calendar_plan_submitted = 1` 並導回申請列表；未齊檔由 §43 排程與 §41 提醒承接。
2. **前端**：若有必填題既無已存檔、本次也未選新檔，攔截 submit 顯示**缺件確認 modal**（同意後帶 `acknowledge_incomplete` 再送）；與「自動取消」期限文案對齊 deadline 計算。
3. **管理端**：改以 `verification_manager::get_questions_for_courses()` 列出全部題目，無檔案列顯示「尚未上傳」與總覽進度條；empty state 改為「無任何題目」才顯示空狀態。
4. **業務端可觀測性**：`tracking_detail.php` 回應加 `Cache-Control: no-store`；已審項目顯示「審核於 YYYY-MM-DD HH:MM」；管理端成功訊息帶**題目名稱 + 通過/未通過**，找不到檔案列時改 `NOTIFY_ERROR` 並帶題名。

### 未來如何避免
- 「可選／可後補」流程不得在後端用「必填上傳」當唯一 gate；gate 應與規格文件同一詞（送出 vs 開課前補齊）。
- 管理列表若資料來自「有子表才出現」，必問：空集合時父層題目是否仍應顯示？
- 跨角色協作頁面：預設加 no-store 或版本參數，並在 UI 露出「最後審核時間」以利排除快取誤判。

---


