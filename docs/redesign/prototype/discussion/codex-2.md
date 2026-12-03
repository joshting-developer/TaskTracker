# Codex 2 全站設計審查

本輪是三方討論意見, 尚未視為設計核准。只新增本檔, 不修改 HTML、shared/、截圖或產品程式, 不 commit

審查依據：prototype/README.md、screens.md、../audit.md 及 docs/project-engineering-bindings.md。沿用核准的 a6 品牌藍與密度, 不另提視覺方向。這次也依中文文案規範與 UI UX Pro Max／Design Taste 的介面檢查原則審查

檢查全部六個 HTML 的結構、狀態宣告與相關樣式／腳本, 對照截圖清冊：index 76、project 270、personal 57、workspace 84、auth-admin 135、kit 27, 共 649 個預期截圖檔都存在。另以 63 張既有截圖的索引圖目視抽查 1440／768／390, 包含核心任務流程、無權限／唯讀、設定、時程、帳戶、邀請與平台管理；不是逐張放大檢查全部 649 張。用 file:// 瀏覽器讀取八個關鍵狀態的可見內容, 沒有啟動服務或連接 API

這是設計審查, 不代表產品授權、資料保存、SMTP 或 revision 已驗收。以下「必修」是整合設計稿前需補齊的內容或證據, 不要求現在實作產品

## 必修

### R01 核心流程仍分岔到舊設定與不同完整卡片

- 位置：index.html#board 的「修改範圍／看板設定」、#peek 的「開啟完整頁」、#list 的「新增卡片」；index.html#boardcfg、#settings
- 問題：看板仍連到同檔舊版 #boardcfg；預覽完整頁仍開同檔 #issue, 沒有串到 project.html#issue-full；新增卡片仍連回 #list。專案新頁與舊草稿同時可到達, 無法順著流程審查建立、編輯與返回。shared/shell.js 的「建立」也只有 project.html 接線
- 建議修改：整合時統一完整頁與建立卡片目的地, 同一張合成卡沿用卡號與內容, 返回時保留原看板／清單位置。將舊設定連結改到 project.html 後移除重複草稿, 統一全域建立入口。不必接 API, 但原型要能走通這條路
- 依據：screens.md 已明訂整合時移除舊設定；audit 的 IssuePanel／IssueDetail 雙入口風險

### R02 看板篩選提示與實際卡片、WIP 口徑不符

- 位置：index.html#board/filtered；shots/index-board-filtered-1440.png、index-board-filtered-390.png；project.html#boardcfg
- 問題：提示寫「負責人：王小宇」「4 / 24 張」, 手機卻仍看得到進行中五張卡及其他負責人, 包含陳小晴的 PV-104。桌面也保留原卡片集合。欄頭 4＋5＋1＋2＋13 合計 25, 上方寫 24 張另加 1 張, 分母是否含手動加入沒有說清。project 設定寫每位負責人上限 4, index 卻以狀態欄 5 / 3 表達 WIP
- 建議修改：畫出真正只含命中卡片的結果, 把畫面命中數、完整收錄去重總數、每位負責人 WIP 分開標示。各檔用同一組上限與合成資料；超限仍允許移動, 不把整欄卡數當成按負責人計算的 WIP
- 依據：audit「WIP 上限」與「看板欄／泳道數量」；README 看板篩選兩種分母規範

### R03 無權限預覽仍保留來源資訊, 同時出現兩張卡的識別

- 位置：index.html#peek/forbidden；shots/index-peek-forbidden-390.png
- 問題：內容雖隱藏, 預覽標頭仍寫 PV-104、Pavenro App 並提供完整頁入口；無權限提示又說客戶專案・禾田、HT-052。撤權情境仍透露來源, 且卡片身份互相矛盾
- 建議修改：無權限時一起隱藏來源標頭與完整頁入口, 只留一般性權限提示、關閉與安全返回。若原本已知的識別要保留, 需先定義允許保留範圍, 不能把不同專案資料混在同一張預覽

### R04 唯讀不是只補一列提示, 所有修改入口需一致處理

- 位置：project.html#issue-full/readonly、index.html#board/readonly、#list/readonly；workspace.html#ws-general/forbidden
- 問題：瀏覽器確認封存卡片仍有可按的「連結卡片」；project 目前靠按鈕中文字正規式隱藏動作, 漏了這項。index 唯讀看板仍可「修改範圍」, 點開卡片也會進無唯讀狀態的頁面。workspace 無權限頁仍顯示儲存
- 建議修改：每個入口明列可讀／可寫狀態, 用能力對應設計, 不靠文字判斷。唯讀查看設定可保留, 但目的頁必須仍唯讀；封存的管理者還原入口與一般唯讀成員要分開。不要把隱藏按鈕當服務端授權驗證

### R05 工作空間成員管理少了既有功能

- 位置：workspace.html#ws-members；現行 frontend/src/components/WorkspaceSettings.vue:129–135
- 問題：原型只有靜態角色、邀請／重寄／撤回, 沒有現行的角色調整、啟用／已停用篩選、停用與恢復成員, 也未呈現 canChange／canSetStatus 的禁止操作情境。這些不是移到專案成員就能取代的能力
- 建議修改：補工作空間角色調整、停用確認、已停用清單、恢復與額滿／衝突狀態；擁有者或受限制對象應清楚顯示不可修改。專案角色維持在 project.html, 不混用

### R06 邀請成功畫面與人數上限契約矛盾

- 位置：auth-admin.html#invite、#invite/full；workspace.html#ws-members；notes-auth-admin.md 的額滿待決項
- 問題：正常可接受邀請頁寫「7 位成員」, 工作空間頁則是 3 / 5 或 5 / 5。工程契約已明訂最多 5 位有效成員、擁有者計入、待接受邀請不佔位, 不能因尚未找到後端實作就刪掉額滿設計。若 7 位是保留的舊超額空間, 正常頁不應可直接增加有效資格
- 建議修改：正常邀請使用同一組未額滿資料, 超額／額滿另畫不能加入的頁與返回方式；明確寫「有效成員」, 保留重驗名額。角色標成「工作空間角色」, 避免被看成專案角色

### R07 衝突差異與錯誤文案過度套版

- 位置：project.html#settings-statuses/conflict、#members/conflict、#boardcfg/diff、#issue-full/time-conflict；workspace.html#ws-general/error、#ws-members/conflict
- 問題：project 多種資源的差異都使用「說明：本週交付／本月交付」, 看不到狀態、角色或工時真正衝突欄位；工時衝突只說修改過, 沒有舊值／新值。workspace SMTP 測試失敗還先出現「無法取得最新資料」, 與下方連線失敗原因混在一起；成員頁則沿用「設定草稿」提示, 沒交代衝突對象
- 建議修改：各資源至少提供一組可對照的欄位差異、操作者、時間、保留草稿與安全重做流程。SMTP 分開載入失敗、測試連線失敗和儲存失敗；重試不應跳到看似成功的預設狀態卻未說明發生什麼事。這也是目前最明顯的套版感來源

### R08 手機公開功能圖仍使用桌面縮圖

- 位置：auth-admin.html#features-tasks；shots/auth-admin-features-390.png
- 問題：390 的功能介紹圖仍把桌面清單縮進窄欄, 卡片內容與操作無法辨識。首頁已有手機圖, 功能頁沒有一致套用
- 建議修改：使用 390 版任務清單截圖或只裁切一小段實際功能, 讓卡號、狀態與操作可以閱讀；不要把整張桌面工具縮小當成手機功能示範

### R09 缺少指定狀態與可重跑的截圖宣告

- 位置：index.html 的 script#screens；auth-admin.html 的 script#screens；screens.md
- 問題：所有「已宣告」截圖都存在, 但不等於分配表全覆蓋。index 有 listmenu／listsel 的互動與別名, 清冊卻沒有它們, 批次列與清單選單無法隨 capture.mjs 重跑；今天頁「加入／移除小工具」沒有對應畫面。auth 的登入／註冊沒有分配表要求的 loading 宣告與畫面
- 建議修改：補批次選取、清單選單、小工具管理與登入／註冊送出中狀態, 全部列入清冊並截三種寬度；小工具不能只剩固定首頁版面。project 的 diff 頁已可到達但也未列入清冊, 補入需討論的實際差異狀態

### R10 看板收錄設定少了基準的條件與手動結果

- 位置：project.html#boardcfg；index.html#board 上方收錄說明
- 問題：看板宣稱只收「12 月協作版」, 新設定卻只有類型與 Epic 展開, 沒有里程碑等條件的輸入。手動選卡只有一個選項, 沒有搜尋、已選卡或預覽的結果狀態, 無法判斷既有收錄能力是否保留
- 建議修改：依既有 BoardIssueScope 能力補必要條件, 同一組設定即時產生同一句範圍說明；另畫手動搜尋／多選／移除與無結果。例外維持預設收起, 不用回到查詢語法才能操作

### R11 跨檔對話框的鍵盤與離開草稿行為不一致

- 位置：auth-admin.html#profile、#tokens, personal.html#notes/convert、#notes/handoff, index.html#peek、#search；對照 project.html 底部 keydown 邏輯
- 問題：project 有局部 Escape／Tab 循環, 其他檔沒有同等行為；auth 的關閉／取消按鈕沒有接回背景頁, 無法走完帳戶流程。文字宣稱草稿自動保存, 卻沒有離開再返回的設計證據
- 建議修改：先統一對話框初始焦點、Tab 邊界、Escape、關閉後焦點返回與草稿處理規則, 原型接上安全關閉。搜尋與側邊預覽也要有鍵盤關閉方式；不要求現在建產品草稿儲存機制

### R12 個人頁仍有內容與計數不一致

- 位置：personal.html#inbox、#inbox/allread、#notes/record；shared/shell.js 的固定通知徽章
- 問題：個人分頁為任務 2＋紙條 1, 外框卻固定 5 則未讀。點全部已讀後只在初次載入才更新數字的程式不會隨 hashchange 同步；紙條轉卡後選中／標題仍是「週五驗收項目」, 結果文字卻說「匯出欄位整理已轉成 PV-218」
- 建議修改：統一未讀資料與外框徽章, 全部已讀後立即同步分頁及總數；轉卡、交接、結果紀錄沿用同一張紙條, 明列操作者與卡號。撤權通知不納入可見內容計數

## 建議

### S01 帳戶入口與導航接線統一

- 位置：shared/shell.js 底部自己、auth-admin.html#account、各檔標題列搜尋
- 問題：外框自己直接開 #profile, 新畫的 #account 選單與切換工作空間入口到不了；project／personal／workspace 的搜尋也沒有 index 的行為。API 文件與公開功能分類多處仍連回自己或首頁
- 建議修改：整合時選定「先開選單」或「直接開帳戶」, 不留兩套說法；跨檔搜尋連到同一面板。API 文件保留既有文件目的地；功能分類若只畫一頁, 在交接清楚列出其餘待補, 不當成全部完成

### S02 首頁語句去掉打招呼, 保留工作情境

- 位置：index.html#home 的「早安，小宇。」
- 問題：是核准基準的原文, 但與 README 不用打招呼式開頭不一致, 且時間不會隨情境變化
- 建議修改：保留「2 張卡等你驗收、1 則提及、本週 3 張到期」, 去掉早安即可, 不另加標語或副標

### S03 平台總覽用小表交代存量與活躍口徑

- 位置：auth-admin.html#admin 的 .stats 與每日成功寫入
- 問題：橫排四個大數字仍像 KPI 開場；存量、近七日活躍不同時間口徑混在一起。頁面雖有活躍定義, 缺統計截至時間與完整起訖日。前期比較不是必要條件, 也不應為了有比較就要求後端新做數據
- 建議修改：帳號／工作空間存量改成小表, 活躍數用「期間／有效總數／活躍定義」同行說清。每日寫入圖保留零基線與數值表, 標單位為成功請求次數及年份／起訖；合成日期星期需統一, 現在 2026 年背景卻把 12/3 標為星期三

### S04 手機卡片頁優先顯示卡片內容

- 位置：project.html#issue-full、index.html#issue；shots/project-issue-full-390.png
- 問題：兩套欄位區在手機皆佔較長的首屏, 新完整頁又有十一項欄位, 使用者要先滑過欄位才能看到標題與內容
- 建議修改：依 a6 保留欄位移上方, 但把狀態、負責人、到期日外的欄位預設收合, 提供「更多欄位」。完整頁／預覽用相同卡片事實與欄位順序

## 主張提升到 shared/ 的項目

| 共用項目 | 現有位置 | 建議邊界 |
| --- | --- | --- |
| 對話框焦點與關閉行為 | project.html 的 keydown、各檔 .scrim／.dialog | 統一初始焦點、循環、Escape、返回焦點、草稿離開確認；不要搬以文字正規式判斷權限的寫法 |
| 響應式資料列與內容邊距 | project.html 的 .rows／.r, workspace.html 的 .report, personal.html 的 .rowitem | 統一列高、手機欄名與換行, 保留各頁的資訊優先順序, 不把所有清單都變成很長的逐欄表單 |
| 頁內分類與分段切換 | project.html 的 .categories, personal／workspace 的 .localnav, auth-admin 的 .seg | 統一選中、焦點、手機換行及 aria-current／selected, 與主導航分清楚 |
| 範圍標籤與套用狀態 | index.html 的 .chip, workspace.html 的 filters | 共用可清除條件、已套用／待套用顯示, 匯出引用同一個已套用範圍 |
| 衝突／錯誤提示框架 | kit.html, project／personal／workspace 的 banner | 只共用版面、語意與動作位置；資源名、差異欄位、錯誤原因各頁提供, 不共用假文案 |
| 卡片欄位面板與側邊預覽 | index.html 的 .peek／欄位, project.html 的 .facts | 統一手機收合、唯讀、無權限、返回行為；來源資料與路由由畫面提供 |
| 骨架與無資料狀態 | kit.html、index 的 .bskel、各檔列表 | 依清單／看板／表單保留原本版面, 不用空容器假裝完成載入設計 |
| 通知徽章更新入口 | shared/shell.js, personal.html | Shell 接收目前工作空間的可見未讀計數, 任務與紙條分開、總數一致 |

不主張先把 .stats 與 .bars 提升成通用儀表板元件。先修口徑與版面, 目前只有平台頁使用；一次性 Token 原文區也先留在帳戶頁, SMTP 密碼不應套用可回顯／複製的元件

## 給整合成員

先處理 R01–R06 的路由、資料與權限一致性, 再補狀態和手機視圖, 修後重跑受影響清冊。目前不因截圖齊全就宣告所有功能保留或全站可用。三方意見收斂後再整合／commit；正式改版仍等待 Josh 指令
