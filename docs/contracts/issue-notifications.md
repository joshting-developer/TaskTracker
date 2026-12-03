# Issue 通知收件匣與通知設定

Season 3 第一批（TT-190、TT-324, 原 TT-316 已併入 TT-324）。本文定義行為與介面邊界, 實作時發現不足直接修正本文並在卡片說明。範圍與排程見 [Season 3 規劃](../season-3-roadmap.md)

## 現況

- Issue 通知：`IssueService::notify()` 寫入 `issue_notifications`, `status` 固定 `preview`, `kind` 為 `assigned／comment／status／status_important／epic`。收件者只有負責人, 狀態改變另加建卡者（`created_by_id`）。已排除操作者自己與沒有 `issue.read` 的人, 沒有已讀欄位, 也不寄信
- 紙條通知：`todo_notifications` 有 `read_at`, 右上鈴鐺、未讀數與「全部已讀」都只讀這張表（`TodoReadRepository`）
- 專案「通知預覽」：Session `GET /api/v1/projects/{project}/notifications`, 管理者有 `notification.readTeam` 可看全專案；TT-314 起前端只在本地顯示
- 公開 API：`GET /api/public/v1/notifications`（`listMyNotifications`, read scope）, 以 `after`（遞增內部 ID）＋`limit`（1–100）讀本人 Issue 通知, 回傳 `nextAfter／hasMore`。目前已在有界批次中重查專案讀權
- 留言只存作者名稱（`issue_comments.author`）, 沒有作者 ID；`@名字` 只是文字
- 平台寄信：`MailDeliveryService` 把信件存進 `mail_deliveries`（收件人與內容加密）, 交易提交後派送 `SendTransactionalMail`（3 次, 退避 30／120 秒）。SMTP 來自環境變數, 只有擁有者有 `smtp.verify`

## TT-190：站內收件匣、追蹤者與 mention

### 跟紙條通知的界線

- 兩種通知分開儲存, 不合併資料表。紙條通知的產生規則、權限與「只有承辦人能處理」不變
- 右上鈴鐺改成統一收件匣：分「任務」「紙條」兩個分頁, 也可看「全部」。未讀數是兩者加總, API 分開回傳
- 「全部已讀」依目前分頁分別處理；「全部」分頁會兩種一起標記
- 紙條既有的 Session 端點維持相容, 不改路徑與回應

### 收件規則

一次操作對每位收件者只產生一則通知, 依下列順序取第一個符合的原因當 `reason`：`mention` → `assignee` → `reporter` → `watcher`

| 事件 | `kind` | 負責人 | 建卡者 | 追蹤者 | 被提及者 |
| --- | --- | --- | --- | --- | --- |
| 指派給某人 | `assigned` | 新負責人 | — | — | — |
| 新留言 | `comment` | 是 | 是 | 是 | 是（`kind` 改 `mention`） |
| 狀態調整 | `status`／`status_important` | 是 | 是 | 是 | — |
| 已關閉 Epic 的子卡被更新 | `epic` | Epic 負責人 | — | Epic 追蹤者 | — |
| 描述新增提及 | `mention` | — | — | — | 是 |

共通條件, 在產生當下逐一檢查：

1. 操作者自己不收
2. 收件者是同工作空間、未停用的成員, 而且當下對該專案有 `issue.read`；沒有就略過, 不因為被提及或追蹤而取得讀權
3. 同一則留言或描述重複提及同一人只算一次；描述編輯只通知「這次新增」的提及, 舊的不重發
4. 寫通知與寫卡片在同一個交易, 卡片寫入失敗就沒有通知；同一個 requestId 重送不重複產生

「建卡者」沿用 `issues.created_by_id`；舊卡補不到的保持空白, 不猜。

### 追蹤（watch）

- 自動追蹤：建卡者、被指派的人、留言者、被提及的人。自動追蹤只建立一次, 使用者取消後不會因為下一則留言又自動加回（記錄 `unwatched_at`）
- 手動：卡片詳情的追蹤按鈕可切換；只能改自己的追蹤, 需要 `issue.read`
- 追蹤者列表只顯示有讀權的成員；失去讀權的人保留資料但不顯示、不通知

### mention

- 編輯器輸入 `@` 時列出「對這張卡有讀權」的成員候選（名稱＋email 末段區分同名）, 選取後寫成 `@[顯示名稱](member:<成員公開ID>)`；畫面渲染成名稱標籤, 不顯示 ID
- 只解析留言與卡片描述；程式碼區塊、行內程式碼、引用區塊與連結文字內的不算。手打的 `@名字` 不解析、不通知
- 伺服器端以成員公開 ID 重新驗證, 不信任前端候選；ID 不存在、已停用或無讀權就保留文字但不通知
- 單則內容最多通知 20 位被提及者, 超過的只保留文字
- 公開 PAT 寫入留言或描述時使用同一語法, 規則相同
- 留言作者目前只存名稱。本卡新增 `author_member_id`（可空）, 讓「留言者自動追蹤」與「不通知自己」有穩定依據；舊留言不補

### 資料模型

沿用 `issue_notifications`, 以 migration 新增（照 [controlled-migrations](../controlled-migrations.md)）：

- `read_at`（datetime(6), 可空）
- `reason`（string 20：`assignee／reporter／watcher／mention`）
- `actor_member_id`（可空, 外鍵指工作空間成員）
- 索引：`(workspace_id, recipient_id, read_at, id)`、`(workspace_id, recipient_id, id)`
- 既有通知 `read_at` 全部補成 migration 執行時間, 上線後不會突然多出大量未讀

新增 `issue_watchers`：`workspace_id／project_id／issue_id／member_id／source（auto／manual）／unwatched_at／created_at`, 唯一鍵 `(workspace_id, issue_id, member_id)`, 外鍵沿用三欄 workspace／project 範圍。

`status` 欄位保留給 TT-324 寄信狀態使用, 本卡不改語意。

### 網頁 Session API

| 方法與路徑 | 說明 |
| --- | --- |
| `GET /api/v1/inbox?tab=all\|issues\|todos&unread=0\|1&page&perPage` | 統一收件匣；`perPage` 預設 20、最多 50, `page` 最多 501。排序 `created_at` 新到舊、公開 ID 次排序。單筆 `type（issue／todo）/id/kind/reason/subject/actor/identifier/issueId/projectId/todoId/readAt/createdAt` |
| `GET /api/v1/inbox/unread` | `{issues, todos, total}` |
| `POST /api/v1/inbox/read` | `{ids:[...], requestId}`, 一次最多 100 筆, 只會標記本人可見的通知 |
| `POST /api/v1/inbox/read-all` | `{tab, before, requestId}`, `before` 是畫面載入時間, 避免把剛進來的新通知一起標成已讀 |
| `GET／PUT /api/v1/projects/{project}/issues/{issue}/watch` | 讀取或設定本人追蹤；PUT `{watching:boolean, requestId}`, 同值重送視為成功 |
| `GET /api/v1/projects/{project}/issues/{issue}/mention-candidates?search=` | 有讀權成員, 最多 20 筆 |

讀取一律 join 目前讀權：列表、未讀數、標記已讀都只算「收件者本人、成員未停用、對該專案仍有 `issue.read`」的通知。查詢須有界, 不可逐筆查權限造成 N+1；權限以專案集合預先算好後放進 SQL 條件。點擊通知導向卡片, 同時標記已讀。

既有 `/api/v1/todo-notifications*` 保留給舊畫面相容；新收件匣上線後前端改用 `/api/v1/inbox`。

### 公開 PAT API

OpenAPI 小版本加一（目前 0.28.0 → 0.29.0, 若期間有其他變更則順延）, 只做向後相容的擴充：

| operationId | 方法與路徑 | scope | 說明 |
| --- | --- | --- | --- |
| `listMyNotifications` | `GET /api/public/v1/notifications` | read | 新增選用 query `unread=1`；單筆新增 `reason`、`readAt`（未讀為 `null`）。`after／limit／nextAfter／hasMore` 不變, 現有 Agent 不需要改 |
| `markMyNotificationsRead` | `POST /api/public/v1/notifications/read` | write | `{ids?:[...最多100], before?:datetime, requestId}`；給 `ids` 標記指定通知, 只給 `before` 標記該時間前全部；回傳 `{updated}` |
| `getPublicIssueWatch` | `GET /api/public/v1/projects/{project}/issues/{issue}/watch` | read | `{watching, source}` |
| `setPublicIssueWatch` | `PUT /api/public/v1/projects/{project}/issues/{issue}/watch` | write | `{watching, requestId}` |

- 公開 API 只提供 Issue 通知, 紙條仍走既有 `/todos` 系列, 不在 `listMyNotifications` 混入
- `listMyNotifications` 同樣要補上「當下仍有 `issue.read`」的條件
- Token 能力是本人權限與 scope 的交集；PAT 標記已讀和網頁共用同一個 `read_at`
- 同步更新 `docs/` 的 Agent 指南、`/api/public/docs/agents.md`、task-tracker-usage Skill 的 `notifications` 說明與 CLI（新增 `notifications --unread`、`notifications-read`）

### 權限移除

- 被移出專案或專案權限降到沒有 `issue.read`：舊通知保留但不出現在列表、未讀數與公開 API；權限恢復後再出現
- 成員停用或移出工作空間：Session 與 PAT 都立即失效；通知與追蹤資料保留, 不刪除
- 卡片刪除：通知與追蹤跟著卡片刪除流程處理（目前外鍵是 restrict, 刪卡流程要先清掉）
- 追蹤者失去讀權不再收通知, 也不出現在追蹤者列表

## TT-324：通知設定與工作空間寄信

### 兩種 SMTP

- 平台 SMTP（環境變數, TT-189）：註冊驗證、邀請、密碼重設等系統信, 永遠走這組, 不受工作空間開關影響
- 工作空間 SMTP：只用來寄任務通知。沒設定或沒打開, 任務通知只留在站內

### 工作空間 SMTP 設定

新增 `workspace_mail_settings`（每個工作空間一筆）：

| 欄位 | 說明 |
| --- | --- |
| `host`、`port` | 必填；port 1–65535 |
| `encryption` | `tls`（STARTTLS）／`ssl`（SMTPS）／`none`；`none` 只允許在本機環境 |
| `username` | 可空 |
| `password` | Laravel `encrypted` cast 保存；可空 |
| `from_address`、`from_name` | 寄件人；`from_name` 預設工作空間名稱 |
| `enabled` | 寄信開關, 預設 `false` |
| `verified_at`、`verified_fingerprint` | 最近一次測試成功的時間, 以及當時 host／port／encryption／username／password 的雜湊 |
| `email_events` | JSON, 要寄信的通知類型白名單, 預設 `assigned`、`mention`、`status_important` |
| `revision`、`updated_by_member_id`、`updated_at` | |

規則：

- 只有工作空間擁有者與管理者可以讀寫（新增 `workspace.mail.manage`, 給 `owner`、`manager`）
- 讀取回應不含密碼, 只回 `passwordSet:boolean`。更新時不送 `password` 代表沿用舊值, 送空字串代表清除
- 密碼不寫進 log、操作紀錄、例外訊息、queue payload 或錯誤回應；錯誤只回「連線失敗／驗證失敗／TLS 失敗」這類分類
- 「測試連線」只做連線與登入驗證, 不寄信；可以先用表單上還沒儲存的值測試。成功後才寫入 `verified_at` 與指紋
- 連線欄位變更後指紋不符, 系統自動把 `enabled` 關掉, 必須重新測試
- `enabled` 只有在指紋相符時才能設成 `true`, 否則回 `MAIL_NOT_VERIFIED`
- 主機只接受網域或公開 IP；拒絕 localhost、內網、link-local 與雲端 metadata 位址（本機環境例外, 讓 Mailpit 可用）, 避免 SSRF
- 更新要帶 `expectedRevision`, 版本不符回 `REVISION_CONFLICT`
- 測試連線每個工作空間每分鐘最多 5 次

Session API：`GET／PUT /api/v1/workspace/mail-settings`、`POST /api/v1/workspace/mail-settings/test`。本季不提供 PAT 入口。

### 專案通知設定

新增 `project_notification_settings`（每個專案一筆, 沒有資料時視為全部開啟）：

- `disabled_kinds` JSON：可關閉 `assigned／comment／status／status_important／epic／mention`
- 需要 `project.update`（專案管理員以上）；一般成員看不到這個設定
- 關掉的類型「不產生」站內通知, 也不寄信；已經產生的舊通知不受影響
- 小待辦通知是工作空間層級, 不在設定裡, 不能關
- 更新要帶 `expectedRevision`；同內容重送視為成功
- Session API：`GET／PUT /api/v1/projects/{project}/notification-settings`；本季不提供 PAT 入口

### 寄信流程

一則通知要寄信的條件：專案沒有關掉這個類型 → 工作空間 `enabled` 為 true 且指紋相符 → 類型在 `email_events` 白名單 → 收件者成員有效、有 email、當下仍有讀權。

- 產生通知的交易內只寫一筆待寄紀錄, 交易提交後才派送 queue job；不在 HTTP 請求中連 SMTP
- 去重：`(workspace_id, issue_notification_id)` 唯一, 同一則通知最多一封信；job 重跑先確認狀態, 寄過就略過
- 重試：沿用 `SendTransactionalMail` 的 3 次、退避 30／120 秒；寄送前再檢查一次開關與讀權, 條件消失就標成 `skipped`
- `issue_notifications.status` 改成實際狀態：`in_app`（不寄信）／`queued`／`sent`／`failed`／`skipped`；舊資料的 `preview` 視同 `in_app`
- 信件內容只放卡號、標題、事件摘要與卡片連結, 不放附件內容；留言內容截斷 500 字
- 寄件 transport 用工作空間設定動態建立, 不改全域 mailer 設定, 也不影響平台 SMTP

### 通知預覽

專案「通知預覽」頁改名為「專案通知紀錄」, 正式環境也開放：有 `notification.readTeam` 的管理員看全專案, 一般成員只看寄給自己的。顯示每則通知的收件者、類型與寄送狀態, 方便查「他有沒有收到」。不顯示信件全文以外的秘密。原本只在本地顯示的限制移除。

### 本季不做

- 個人通知偏好（不想收某類信）, 之後真的需要時再開卡；屆時規則是個人只能關掉自己的, 不能打開專案已關的
- 推播、Webhook、每日摘要信

## 驗收測試

測試一律用合成資料與隔離服務, 不連正式站、正式資料庫或真的 SMTP。

### TT-190

- 後端 Feature（依目前測試基底使用隔離 MySQL；SQLite 已不支援）：
  - 每種事件的收件者矩陣；操作者自己不收；同一人只收一則且 `reason` 正確
  - 沒有讀權的人：被提及、被追蹤、被指派都不收
  - mention：語法解析、程式碼區塊與引用不算、手打 `@名字` 不算、ID 偽造或跨工作空間被拒、20 人上限、描述只通知新增的提及
  - 自動追蹤與取消後不會自動加回
  - 已讀、批次已讀上限、`read-all` 的 `before` 不影響之後的新通知
  - 移出專案後列表、未讀數、公開 API 都看不到；恢復後再出現；停用成員 PAT 401
  - 跨 Project／Workspace 隔離
  - 列表與未讀數的查詢次數固定（N+1 檢查）, 分頁上限
  - requestId 重送不重複產生通知
- 公開 API：`PublicApiContractTest` 覆蓋新 operation 與新欄位；舊呼叫（不帶 `unread`）回應相容
- 前端 build 與既有檢查；真瀏覽器（隔離本機服務）走一次：被指派 → 鈴鐺未讀數 → 點擊進卡片 → 已讀；留言 @ 候選與渲染；追蹤切換。1440／768／390 三種尺寸截圖給 Josh 核准

### TT-324

- 後端 Feature（隔離 MySQL）：
  - 權限：一般成員不能讀寫工作空間郵件設定與專案通知設定
  - 秘密：讀取回應、錯誤回應、log、操作紀錄與 queue payload 都找不到密碼（測試中斷言字串不存在）
  - 開關：沒測試成功不能打開；改連線欄位後自動關閉
  - SSRF：內網與 metadata 位址被拒
  - 專案關掉某類型後不產生新通知、舊通知保留；小待辦通知不受影響
  - revision 衝突與同內容重送
  - 寄信：`Mail::fake()`／`Queue::fake()` 驗證只有符合條件的通知入列、同一則只寄一次、重試前條件消失會 `skipped`
  - 系統信在工作空間開關關閉時仍照常寄出
- 本機寄信：用隔離本機服務附的 Mailpit 收信, 確認寄件人、主旨、連結正確；真的對外寄信要 Josh 另外同意
- 真瀏覽器：工作空間郵件設定（測試連線成功／失敗、開關限制）、專案通知設定、專案通知紀錄, 三種尺寸截圖給 Josh 核准

## 交付順序

1. TT-190 先完成並改成待驗收, 產出通知事件、收件匣與追蹤
2. TT-324 接在後面, 加上專案設定的「不產生」判斷與寄信
3. 兩張都在本機與隔離服務驗證；部署另外由 Josh 決定

## TT-190 實作補充

- 成員公開識別沿用既有 API 的 User ID（不是 workspace_members 內部數字鍵）
- 目前 TestCase 強制隔離 MySQL, 不為本功能重新引入 SQLite
- 受控 migration 是新增 schema, 舊 HTTP 版本可繼續使用原欄位；新 HTTP 版本須等 migration 完成才啟用。down 會刪除本功能的新資料, 僅供隔離副本驗證, 正式回退先維持舊 HTTP
- 新建卡片尚無 Issue ID, 候選選單使用 GET /api/v1/projects/{project}/mention-candidates, 同樣重驗 issue.read；既有卡片沿用卡片範圍候選入口
- 同操作含指派、狀態與描述 mention 時, 每位收件者只寫一則, mention 優先
- 共用 task-tracker-usage CLI 位於工作樹外, 本次不修改；整合時另補 notifications --unread 與 notifications-read

## TT-324 實作補充

- 正式環境啟用「專案通知紀錄」, 僅有 notification.readTeam 的管理員可讀, 不再提供平台 SMTP 診斷按鈕；工作空間 SMTP 改在工作空間設定頁管理
- 測試連線只做 TLS／AUTH, 不提交郵件；儲存前草稿測試只保存驗證指紋與時間, 不保存草稿密碼
- SMTP DNS 的所有解析結果都須通過目的地限制, 連線固定到本次解析 IP, TLS peer_name 保留原主機名, 防止檢查後重新解析到內網
- 工作空間 SMTP 密碼 encrypted cast 保存, HTTP、receipt 結果與 queue payload 不包含密碼；receipt 只保存輸入雜湊, 不保存輸入原文
- outbox 唯一鍵避免同通知重複排信；queued -> sending 是持久狀態轉換。僅 TLS／AUTH 預連線失敗可自動重試（3次、30/120秒）；提交 DATA 後若結果不確定, 標為 failed, 不自動重寄。程序中斷留在 sending 也不自動重寄, 需人工確認, 避免重複交付
- 佇列配置不可為 sync/null。無可用 queue 時保留 failed／QUEUE_UNAVAILABLE, 不在 HTTP 內改同步寄信
- 新增 migration 尚未套用；發布前必須以副本驗證並按 controlled-migrations 執行, 不讓新 HTTP 提前讀取新 schema
