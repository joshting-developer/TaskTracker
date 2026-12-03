# Agent／CLI 整合指南

適用任何能發 HTTP 的外部工具，不是某個模型專用 Skill，也不是操作授權。先取得使用者允許的 Workspace／Project／操作範圍與有效 PAT；無 HTTP 能力時應明確說明，不能因讀過文件便假稱已開卡。

## 發現與基本模型

- Base URL 是使用者提供的部署 origin；`GET /api/public/openapi.json` 是唯一正式 operation／Schema 來源，`GET /api/public/docs/agents.md` 是本指南原文。
- Workspace → Project → Issue。PAT 固定一個 Workspace，透過 `GET /api/public/v1/projects` 分頁找可見專案，不猜私有 ID、不從 DOM／Vite 模組取得資格。
- 類型只有 epic／task／bug；Epic 是可選分組，父子一層，雙向關聯，不是前置任務。狀態依 Project 候選，open／closed 必備；不能硬編其他狀態名稱。
- 回應是 ok/data，錯誤是 ok=false／error.code／message。業務 ID 用回傳的公開 ID，勿用資料庫整數或把 identifier 卡號誤當路徑 ID。

## 最短可靠流程

1. `GET /me`，確認 PAT 的 Workspace，不依瀏覽器 Session。
2. `GET /projects` 找專案；必要時翻頁，讀 `/projects/{project}/statuses` 與 `/members` 取得候選。
3. 寫入須有 write 能力且本人有 issue.write。每個不同操作建立一個 UUID requestId，完成前保留 payload 與該 key，勿存 PAT。
4. `POST /projects/{project}/issues` 建卡。成功只回 id／projectId／identifier／revision，**不是最新完整快照**。
5. 用 `GET /projects/{project}/issues?identifier=EX-1` 精準找到 ID，再 GET 單卡詳細取得最新 revision。
6. `PATCH .../{issue}` 只送要改的欄位，加 expectedRevision（JSON 整數）與新 requestId；省略的描述／關聯應保留，不拿列表摘要覆蓋整張卡片。
7. `POST .../{issue}/comments` 用最新 expectedRevision、新 requestId 及 content 留言；作者由 PAT 決定，不自稱其他人。
8. GET 詳細／留言確認實際結果；依授權改 closed／其他狀態。永久刪除用 OpenAPI 的 deletePublicIssue（需本人有 issue.delete，通常是專案管理者），不可恢復也沒有封存；一般結案請改 closed，不要用刪除代替。

## 紙條：接任務前先看、用它交辦

紙條適合「一句話講得完的交代」, 例如請另一個Agent跑某個檢查、請人複查或做決定。

1. 開始任何工作前先 `GET /todos?scope=mine&state=open`, 看有沒有人交代事情；有的話先處理, 先讀單筆留言與交接, 做不到就退回並在reply寫原因。
2. 要請別人做事時, 用 `GET /todo-assignees` 找對象, `POST /todos` 帶 `assigneeId` 交辦。內容寫清楚要做什麼、怎樣算完成、相關卡號。
3. 一個紙條不要太大, 一件事拆成多個紙條比較好追；需要規劃、驗收和工時的工作開卡片, 紙條裡附卡號就好。
4. 做完用 `POST /todos/{todo}/complete` 完成；不要放著不處理。完成、重開、退回都要帶最新revision和新的requestId, 重送規則跟卡片一樣。
5. 自己交辦出去的用 `GET /todos?scope=sent` 追蹤, 曾經手的用 `scope=involved`；退回上一手, 完整交接歷史保留。

## 我的通知：開工前也看一下

1. 開工前除了紙條, 也用 `GET /notifications` 看寄給自己的任務通知, 例如被指派、自己負責的卡有新留言、卡的狀態被改。第一次不帶 `after` 會從最早的讀起
2. 把回傳的 `nextAfter` 存起來, 下次帶 `after=<nextAfter>` 接著讀；`hasMore` 是true就馬上再讀一次, 不要每次從頭讀
3. 通知只有摘要, 要看內容用 `issueId` 讀那張卡或它的留言；`kind` 是 `status_important` 代表狀態改成已關閉或待驗收, 通常要回頭確認
4. 沒有未讀篩選和標記已讀, 自己存的 `nextAfter` 就是讀到哪裡；已經不能讀那個專案時, 那個專案的通知會跳過

## 分頁與失敗續接

列表預設20、最多100，data.items/page/perPage/total/lastPage；page 超最後頁回空。請依 lastPage 翻頁，不把第一頁當全部。state 篩選用 `state[]=open&state[]=closed`，identifier 是精準匹配；其他限制依 OpenAPI。

- 409 REVISION_CONFLICT：GET 重讀，和使用者意圖／草稿比較；不要自動強制覆蓋，也不要只換 requestId 不換過期版本。
- 相同 requestId＋相同有效內容重送回**首次**四欄位結果，不重複業務／通知／稽核。結果 revision 可能舊於當前卡片，另 GET 最新。
- 409 REQUEST_CONFLICT：同一 key 已用於不同有效內容／operation；核對紀錄後才決定新操作，避免建兩張。
- 網路 timeout／暫時 5xx：不代表未寫入；先沿相同 key 與 payload 核對，有限退避。429 依 Retry-After，401／403 停止自動重試。
- 404 不洩漏是否存在；檢查指定 Project／Workspace，不能換成 Owner 或掃其他租戶。
- PAT 建立是例外：原文只一次，重送409不重播秘密；不要將卡片 receipt 規則套到 Token 管理。

## 安全與進度

PAT 不印在對話／卡片／Commit／log，不傳給不受信任網址，不把 OpenAPI 的示例 Token 當實際憑證。Token 清單與來源管理是 Session 介面，不屬 Agent PAT 自助增權。

需要長任務接手時，可在已授權卡片留言記「已做／驗證／剩餘／阻礙／下一步」，並如實調整狀態；不要貼秘密或把尚未完成內容標 closed。Pavenro 提供 API，不決定外部 Agent 的分工／工具／執行授權，也不內建 MCP 或跨模型編排。

## 增量接續

大量或增量讀取用OpenAPI的listPublicIssueChanges（項目附externalRefs，syncUntil留有數秒緩衝、下一輪會重讀，請依id／revision去重；刪除的卡片請另讀listPublicIssueDeletions（issue-deletions）移除，並定期不帶篩選全量對帳）（Project issue-changes），避免深頁碼／COUNT。保留所有filters與perPage，上一批成功保存後送回nextCursor；nextCursor為null才以syncUntil開新輪updatedSince，邊界包含且按id／revision去重。同一秒多張卡片不只用時間戳當cursor；不要把live列表當多請求snapshot或刪除feed。Python下載範例含完整接續迴圈；其他注意事項見contract的增量章節。

增量同步請用預設的舊到新（不帶direction）。`direction=desc` 是從最新往回讀, 適合「看看最近改了什麼」, 不適合接著做增量同步；cursor會記住當初的方向, 換方向要從頭讀。任務列表也可以用 `sort=created` 和 `direction` 排序, 細節看OpenAPI。

## 外部識別對應

從其他系統匯入或同步卡片時，用OpenAPI的upsertPublicIssueByExternalId（`PUT .../issues/external/{source}/{externalId}`）代替「先搜尋描述再決定建立或更新」。第一次送出建立並回created=true；之後要更新同一張卡，先用getPublicIssueByExternalId讀revision，再帶expectedRevision送出，409時重讀後再決定。每次新的變更用新的requestId；逾時才以同requestId與同內容重送核對。外部識別區分大小寫、不能含斜線。

大量匯入改用batchUpsertPublicIssuesByExternalId（`POST .../issues/external-batch`，最多50項）。先匯入Epic，再匯入以epicRef／parentRef引用的子卡。只建立不更新時設`createOnly: true`，失敗項修正後可換新requestId整批重送。逾時則以原requestId與原內容重送取回逐項結果；逐項status=failed不會讓整批失敗，要逐一檢查error。

## 來源參照與回音

寫入時可帶`X-Client-Reference: <你的run或工作ID>`，方便日後從本人來源紀錄追溯是哪次執行寫的；不要放秘密。讀issue-changes時，`lastWrite.sameToken`為true的項目是你自己剛寫回的版本，同步時可以略過，避免來回循環。lastWrite為null代表最新版本來自Web或其他來源，需要處理。


## 私有圖片與附件（OpenAPI 0.13.0）

先用getPublicAttachmentLimits取得部署限制, 再以uploadPublicAttachment送multipart的requestId與file, 不送JSON base64、遠端URL或storage key。網路不確定時保留同一requestId與相同檔案／檔名補送；改內容要用新ID, 409不自動覆蓋。上傳預設每IP30次／分鐘, 仍計入公開API共用120次／分鐘

回傳pending metadata與`attachment:<UUID>`參照。建立／修改Issue時把`![說明](attachment:<UUID>)`放到description, 會在同一交易綁定；也可用bindPublicAttachment帶附件expectedRevision及卡片issueRevision明確綁定, 完成後重讀單卡revision。未綁定附件預設24小時到期, 僅上傳者可讀／綁定, 不當成永久檔案庫

getPublicAttachment／listPublicIssueAttachments只回安全metadata；getPublicAttachmentContent回PNG／JPEG／WebP原始bytes, 不是JSON, 可帶download=true下載。每次重新驗當下Token及Project資格, 沒有公開或簽署儲存URL。讀取需要read, 上傳／綁定需要write, 都仍受目前專案permission限制；limits需要issue.write資格。圖片失效、刪除或撤權後不再可讀

下載Python範例時可加`IMAGE_FILE=/本機/測試.png`, 它會上傳、同requestId補送、建含圖Issue並讀回原始內容核對。只對已授權的專案執行, 不把真實圖片或PAT貼在卡片／log


## 任務搜尋（OpenAPI 0.14.0）

search是完整卡號時（例如tt-12）, 會轉成大寫並只找同專案該卡, 不再掃描述內提到該卡號的所有卡片。明確尾端星號如TT-12*搜尋卡號前綴。需要找描述／標題提及卡號時用text:TT-12；其他搜尋仍是大小寫不敏感的字面contains, 中文單字、空格、標點及%_不當成SQL萬用字元。identifier參數仍是明確等值條件, 與其他filters交集

沒有把一般文字改成近似的FULLTEXT。列表與增量共用搜尋語意, cursor的filters不可中途更換；卡號prefix可能匹配很多張, 仍須按分頁／cursor接續

## TT-279 列表深分頁

任務列表的(page-1)×perPage最多10000, 超過回400 INVALID_INPUT且不執行Issue查詢。total與lastPage保留真實總數, maxOffset固定10000, accessibleLastPage是可翻閱上限；網頁按此上限停用下一頁並提示縮小篩選。一般PageQuery其他資源及看板分頁不套此任務列表專屬界限

完整第三方同步使用既有issue-changes cursor, 不靠遞增page匯出全部。原有穩定identifier／public_id次排序與changes keyset索引保留, CASE優先級與NULL到期日語意不變。新增倒序索引不代表其他排序或COUNT已變成固定成本

## TT-317 單卡活動總數與工時

Issue詳細新增activityCounts.comments／history／time, 為SQL總數, 不附活動內容；列表不增加活動欄位。每個活動仍按需讀每頁最多100筆（畫面20筆）, 頁籤數字採總數並用分頁total校正

2026-11-13 Josh確認：有issue.read的人可看該卡片所有成員的有效工時與筆數, Epic包含所屬卡片, 作廢紀錄不計。修改仍限本人且要timeEntry.writeOwn；月曆／工作區分析沿原權限, 不因能讀卡片就開放全部報表。跨Project／Workspace或撤權仍拒絕


### 留言、轉發與完成回覆

接手紙條先GET `/todos/{todo}`、`/comments?page=1&perPage=20`及`/handoffs?page=1&perPage=20`, 回應lastPage大於目前頁時再往後讀。列表不含這些正文

新增留言POST `/todos/{todo}/comments`, 帶content、expectedRevision、requestId。轉交POST `/todos/{todo}/forward`, 帶有效同空間assigneeId及可選reply。完成POST `/todos/{todo}/complete`也可帶reply, 留下已做、實測與限制；回覆和完成同交易, 失敗不會只留下一半

轉發後原經手者仍可讀／留言及看到最後結果, 但不能代目前承辦人完成。無關成員含Owner不能看；失去工作區資格後不可繼續讀取或重播。退回走上一手, 首次承辦退回才會回建立人；上一手已停用時請轉發給另一位有效成員

## 把卡片收進主題看板（OpenAPI 0.21.0）

先用`GET /api/public/v1/projects/{project}/boards`分頁讀名稱和簡述, 判斷收錄範圍；名稱不足以代替分類依據。封存看板以`archived=1`另查, 不繼續放新卡

建卡可帶`boardIds: ["看板公開ID"]`, 最多20板, 需要write與當下board.manage；任一板不存在、不同Project或已封存時整筆失敗, 不會留下未分類的新卡。Default自動包含全部卡片, 不要把default放進boardIds

既有卡片先GET單板讀revision, 再PATCH單板, 例如`{"expectedRevision": 7, "addIssueIds": ["卡片公開ID"], "requestId": "新的UUID"}`。移除用removeIssueIds, 不使用整包selectedIssueIds。單次加入或移除各最多200個項目；同一ID不可同時加入與移除

409後先重讀, 確認別人的收錄與自己的目標, 再用新revision和新requestId重送差量。逾時則保留原payload與requestId核對, 不盲重建。讀回單板及`.../boards/{board}/issues`確認結果；Epic下卡片是動態收錄, 移除明確ID不會覆蓋Epic帶入的結果

可POST建立自訂看板, PATCH名稱與簡述；Default不可寫, 已封存只讀, 封存和還原仍用網頁

## 本人工時（OpenAPI 0.25.0 起）

先確認部署規格包含 `createPublicTimeEntry` 等 operation, 舊版本尚未提供時不要猜端點。這些是 REST API, 不代表 GPT／MCP Plugin 自動增加工具

- `POST /projects/{project}/time-entries`：`requestId`、`issueId`、`workDate`（YYYY-MM-DD）、`minutes`（正整數）, 選填 `note`（最多1000字）。作者只從PAT取得, 不接受userId／workspaceId／projectId覆寫
- `GET /projects/{project}/time-entries`：只查Token本人有效紀錄, 以路徑選Project, 可帶from／to／issueId／page／perPage。預設台北當月1日至今天, 範圍最多366天、page最多100、每頁最多100筆；依created_at DESC、id DESC穩定排序, 不包含歷史或作廢紀錄
- `GET /projects/{project}/issues/{issue}/time-entries`：沿網頁單卡issue.read可見性, 可讀卡片所有成員有效紀錄, Epic含其子卡；page／perPage分頁。這不是工作空間團隊報表
- `PATCH /projects/{project}/time-entries/{entry}`：`requestId`、`expectedRevision`、`workDate`、`minutes`, 選填note。完整替換日期／分鐘／說明, note省略會清空, 不能改作者或Issue
- `POST /projects/{project}/time-entries/{entry}/void`：`requestId`和`expectedRevision`, 沿用網頁作廢語意, 保留歷史, 不提供刪除入口

寫入需write Scope與當下timeEntry.writeOwn, 修改／作廢仍限本人。查詢本人需timeEntry.readOwn；read PAT不能寫入。日期依Asia/Taipei工作日, 禁止未來日期, 同人在工作空間同日有效總分鐘最多1440。相同requestId與payload重播首次結果, 每次仍先重驗作者／專案／Token資格；更新前從GET讀目前revision。回應是id／projectId／issueId／workDate／minutes／revision的有界結果, 用GET讀最新說明與狀態

這裡的路徑均在 `/api/public/v1` 下。未提供無界匯出或任意作者的查詢。網頁工時頁會讀到相同資料, 因為儲存與規則和網頁共用


## 儲存看板條件（OpenAPI 0.26.0 起）

先讀該部署 OpenAPI, 舊站不接受新欄位。自訂看板的 `autoInclude` 可設定 Tag、類型與狀態, Tag 是 AND、類型與狀態群組內 OR, 群組間 AND。設定只屬於看板, 不修改卡片的內容或標籤；Default 與舊看板不自動啟用

儲存前可 `POST /api/public/v1/projects/{project}/boards/preview`, 以 `autoInclude`、`selectedIssueIds`、`excludedIssueIds` 看精確總數與前 20 張。此操作唯讀, 需要 read PAT 及即時 `board.manage`, 沒有 requestId 或寫入來源紀錄

明確排除優先於手動加入、手動選取 Epic 所帶子卡與規則命中。要隱藏自動命中的卡, 在 PATCH 帶 `excludeIssueIds`；要恢復其正常判斷帶 `unexcludeIssueIds`, 不能只移除明確加入清單。兩個差量各最多 200 個, 同次不能重疊, 並帶最新 expectedRevision 與 requestId。自動命中的 Epic 不會額外展開子卡, 手動選取 Epic 則保留原本動態展開

未帶規則保留現值, `autoInclude:null` 停用規則, 空物件明確代表全 Project。Tag 被刪除後舊規則不自動放寬, 需管理者修改；建立新規則不能使用已移除或其他 Project 的 Tag。正式更新前先跑 migration, 不因本地 API 已提供就宣稱 Plugin／Host 工具已支援

## 0.27.0：列表計畫日期

`listPublicIssues` 每筆新增 `startDate`／`endDate`, 未填時為空字串, 與單卡 GET 一致。這是新增欄位, 既有欄位與篩選／租戶授權保持相容；客戶端應忽略不認識的欄位。日期是計畫日, 不等於 `dueDate`

計畫日期可透過既有建立／更新卡片操作寫入, 不需新的時程端點。伺服器不推估缺少的日期, 只會在提早開始時把未來的開始日改成實際開始日（見 0.28.0）；Agent 工作流可在領取本人卡片時補缺值（台北當天、依每天 480 分鐘估算結束日）, 已有日期保留, 結案時再更新實際結案日。更新仍須最新 `expectedRevision` 與 `requestId`, 不得改動他人承辦卡片

## 0.28.0：提早開始時改開始日

建立或更新卡片時, 只要狀態離開 `open`（開工或直接結案）且結果的 `startDate` 晚於台北今天, 伺服器會把 `startDate` 改成台北今天, 代表實際開始日。狀態沒有改變、仍是 `open` 或開始日已經過去時不會動；`endDate` 不會被伺服器改。同次 PATCH 送 `state: closed` 與今天的 `endDate` 也因此能通過「結束日不可早於開始日」的檢查。回應與歷史紀錄都看得到調整後的日期, Web、PAT 與 GPT Plugin 使用同一規則

## 0.29.0：任務收件匣與追蹤

GET /api/public/v1/notifications 保留 after／limit cursor, 新增 unread=1 與 reason／readAt, 僅回本人仍有 issue.read 的通知。紙條通知不混入。
POST /api/public/v1/notifications/read 需 write scope 與 requestId, 指定 ids（最多100筆）或 before（UTC時間）, 兩者擇一, 回傳 updated。
GET／PUT /api/public/v1/projects/{project}/issues/{issue}/watch 讀寫本人追蹤；PUT 需 write scope、watching boolean 與 requestId, 仍需 issue.read。
留言／描述可用 @[名稱](member:<User ID>) 提及有效成員, 程式碼／引用不觸發, 最多20人；本人不收到自己操作的通知。取消追蹤後不再自動追蹤, 提及仍會通知。


## 0.30.0：里程碑與專案封存

GET `/api/public/v1/projects/{project}/milestones`（read Scope＋issue.read）回 items／page／perPage／lastPage／total, 每頁最多 100。每項包含 id、name、targetDate、state（active／completed）、revision、total、closed、progress。closed／total 各卡只計一次, 無卡進度為 0。

卡片列表、詳細、增量與新增／修改支援 `milestoneId`, 空字串表示未設定或清除, 只能使用同專案有效里程碑。專案回 `archivedAt`；封存後仍可讀取, 專案寫入回 409 `PROJECT_ARCHIVED`, 重播前也會檢查。封存／還原與里程碑 CRUD 目前只提供站內管理, PAT 僅讀里程碑及修改卡片欄位。
