# Codex 1 設計審查

2026-12-03 · 三方討論意見, 尚未整合定案

## 範圍與證據

對照 prototype/README.md、screens.md、audit.md 與 docs/project-engineering-bindings.md, 靜態閱讀全部六份 HTML（含 kit）、shared 外框及各成員交接筆記；重點審查 personal、workspace、auth-admin 與 index

檢查各 HTML 的 screens 宣告對應截圖檔：index 26、project 90、personal 19、workspace 28、auth-admin 45、kit 9 個項目, 宣告要求的尺寸均有檔案。這只證明檔案存在, 不代表沒有漏畫流程。目視抽查既有截圖：personal-inbox-1440、personal-notes-390、workspace-time-768、workspace-ws-general-forbidden-390、auth-admin-profile-conflict-390、auth-admin-admin-1440、auth-admin-landing-768、index-peek-390、project-schedule-gantt-390。未逐張目視全部截圖, 未重跑 capture、啟動服務或驗證產品功能

補查現行 WorkspaceSettings.vue、NotificationSettings.vue、PersonalWorkspace.vue、TodoHome.vue 的能力, 以下「缺少」指原型缺少, 不宣稱正式站功能已被刪除

整體品牌藍、分隔線分組、手機報表清單、通知與紀錄分流方向可保留。現在仍有功能與狀態缺口, 建議先處理必修再確認設計完成

## 必修

### M01 工作空間成員管理缺少既有操作

- 位置：workspace.html#ws-members（含 /full、/empty）
- 問題：只有成員文字表與邀請管理, 沒有變更角色、停用、恢復及已停用成員入口。現行 WorkspaceSettings.vue 明確提供這些能力, 不能只保留邀請
- 建議：補角色編輯、停用／恢復確認與衝突、已停用名單／搜尋／分頁；擁有者不可操作的限制按有效權限與 member.canChange／canSetStatus 顯示。額滿仍能管理既有成員

### M02 SMTP 設定縮減了現有能力

- 位置：workspace.html#ws-general、#ws-general/error
- 問題：相較 NotificationSettings.vue, 缺寄件人信箱／名稱、清除已存密碼、加密方式選擇、啟用寄信與事件種類；STARTTLS 單一勾選無法表達 SMTPS。僅畫測試失敗, 沒有驗證成功才能啟用的狀態
- 建議：補齊欄位與測試成功／失敗／尚未驗證狀態, 保留密碼不回顯。名稱與 SMTP 的不同權限需分別呈現, 不將能改名稱等同能管理寄信

### M03 紙條主要工作流程未保留

- 位置：personal.html#notes、#notes/empty、#notes/handoff、#notes/record
- 問題：只畫現有紙條編輯與交接／轉卡, 缺建立、待處理／我交辦的／我經手的範圍、完成／重新開啟／取消等現有 TodoHome 能力。空白畫面沒有建立入口；「匯出欄位整理」連到 /record 後仍顯示「週五驗收項目」編輯器, 交接確認也沒有反映持有人改變
- 建議：補最少一條建立到完成／退回的流程與對應權限, 列表選擇與右側內容需一致；交接完成和轉卡完成分開畫, 避免把兩種成功都導向同一份紀錄

### M04 空白狀態隱藏了恢復操作

- 位置：workspace.html#time/empty、#time-members/empty、#time-projects/empty、#time-trend/empty、#ws-members/empty；personal.html#notes/empty
- 問題：篩選器被包在 data-state-hide="empty loading forbidden" 中, 無資料時無法直接改期間／條件；沒有待接受邀請時連有效成員表也消失。「回到目前內容」只切回有資料示範, 沒有說明真實下一步
- 建議：篩選器留在空白內容外, 提供清除條件／變更日期；邀請區獨立空白, 保留成員管理；紙條空白提供建立。空白文案按情境寫, 不共用「稍後再來」填滿所有頁面

### M05 無權限頁仍有儲存入口

- 位置：workspace.html#ws-general/forbidden；shots/workspace-ws-general-forbidden-390.png
- 問題：內容顯示無權限, 頂端卻仍有藍色「儲存」。原型傳達了可以寫入的錯誤操作模型
- 建議：隱藏儲存與其快捷操作；另畫可讀但不可改的狀態, 不把只讀設定權限一律當成整頁 403

### M06 帳戶版本衝突會捨棄草稿

- 位置：auth-admin.html#profile/conflict；shots/auth-admin-profile-conflict-390.png
- 問題：明寫「重新載入會捨棄這裡的修改」, 與 README 的草稿不能遺失直接衝突
- 建議：並列目前草稿與最新名稱, 提供載入最新版後帶回草稿／複製草稿, 有意放棄才另行確認。保留停用儲存直到解決衝突的做法

### M07 第二層導覽與單列標題契約不一致

- 位置：personal.html#inbox、#notes；workspace.html#time、#ws-general；project.html#schedule-gantt
- 問題：personal／workspace 的 .localnav 在頁首下另開整列, project 時程也另列週／成員／甘特切換；與 a6「頁名＋檢視下拉, 不加第二層導覽」不同
- 建議：主檢視切換併入標題列 picker；設定分類若要例外保留分頁, 三方須明確定義範圍並更新規範, 不直接把各頁目前不同的做法搬進 shared

### M08 日期條件在平板被裁掉

- 位置：workspace.html#time；shots/workspace-time-768.png
- 問題：期間輸入框只顯示到「2026/11/23 – 2026/11/」, 使用者無法完整讀到尚待套用的結束日期。頁面沒橫向溢出仍不代表文字沒裁切
- 建議：拆起訖日期控制項或增加足夠寬度／換行, 三尺寸均能完整讀出日期；補已修改但未套用時的平板截圖

### M09 匯出未套用條件的狀態不完整

- 位置：workspace.html#time/unapplied、#time/export、#time-members、#time-projects、#time-trend
- 問題：input 事件只把匯出連結改到固定 /unapplied, 套用按鈕只跳 #time, 沒有呈現新條件已套用的結果；分頁套用也回總覽。不能據此判定匯出防誤用流程已通
- 建議：畫同一組「草稿條件／已套用條件」, 明確提供套用後匯出與沿用舊條件的選擇；成功後對話框與報表摘要一致, 保持原檢視。可維持靜態, 但需有完整狀態鏈

### M10 收件匣操作後的數字與內容不一致

- 位置：personal.html#inbox、#inbox/allread、#inbox/notes；shared/shell.js toolsHtml
- 問題：頁內是任務 2＋紙條 1 則未讀, 共用工具鈕 aria-label 固定 5 則；點全部已讀只剩一則通知, 其餘紀錄消失。未讀數歸零的程式只在初次載入 /allread 時執行, 點擊後 hashchange 不會更新計數
- 建議：全部已讀保留原通知清單、只改已讀標記與各處數字；紙條與任務範圍及全部已讀作用範圍說清楚, 用同一份示範計數驅動畫面

### M11 卡片連結開到不同卡與舊草稿頁

- 位置：personal.html#inbox 的 PV-218／PV-204／PV-196；index.html#peek 的「開啟完整頁」；index.html#issue
- 問題：個人收件匣不同卡號都連到 index.html#issue 的固定舊卡, 沒有對應來源；完整閱讀已有 project.html#issue-full, 目前仍有多份卡片真相
- 建議：定義一份合成卡片對照, 入口與完整頁卡號／標題一致；整合時將完整頁入口導向 project 版本, 保留必要相容入口並標明哪些是靜態切換

### M12 首頁小工具自訂仍只剩按鈕

- 位置：index.html#home；screens.md 的 PersonalDashboard 列
- 問題：沒有加入／移除小工具、大小與欄數設定的設計狀態, screens 宣告也沒有相關畫面。audit 明定保留現行小工具自訂能力
- 建議：補小工具選擇、移除與尺寸／欄數設定, 包含新成員空白首頁如何選擇, 不必讓預設首頁塞回六種小工具

### M13 登入與公開功能頁覆蓋不足

- 位置：auth-admin.html#login、#signup、#activate、#features-tasks；screens.md auth 列與 audit 公開頁列
- 問題：缺 screens 指定的登入／註冊／啟用載入狀態；功能只畫任務頁, 紙條、工時、API 功能入口沒有對應獨立設計, 公開 /about 也沒有明確對照
- 建議：補送出中／驗證中（防重複操作）畫面與三尺寸, 列出 /about 和每個既有 features 路徑對應；若採同頁分段, 要畫目標段落並保留舊網址導向, 不可只留下導覽文字

### M14 時區設定混淆工時工作日

- 位置：workspace.html#ws-general 的「工作日時區」；auth-admin.html#profile 時區說明
- 問題：workspace 將可編輯欄位稱為工作日時區, 但產品契約的工時工作日固定 Asia/Taipei；現行 WorkspaceSettings.vue 欄位是「顯示時區」選單
- 建議：恢復顯示時區選單, 明寫不改變工時歸屬日；報表保留 Asia/Taipei 工作日。不要讓自由文字輸入暗示可變更工作日政策

### M15 重複的舊設定頁尚待收斂

- 位置：index.html#boardcfg、#settings；project.html#boardcfg、#settings
- 問題：screens 已說 index 兩頁待整合移除, 但目前仍可到達, 舊設定內容可能與正式分類稿分歧
- 建議：整合時移除重複內容並讓舊 hash 導向 project 對應頁, 更新所有入口與截圖清單；不是刪掉產品的既有路由能力

## 建議

### S01 去掉首頁打招呼與版面說明

- 位置：index.html#home「早安，小宇。」、#list 頁尾「已結案的卡號會加上刪除線」
- 問題：前者違反文案檢查清單, 後者解釋視覺規則而非工作資訊
- 建議：首頁直接說待處理數量；頁尾只留顯示數量與分頁。沿用 a6 不妨礙修正文案

### S02 統一設定與報表用詞

- 位置：auth-admin.html#admin、#admin-workspaces 的「工作區」；workspace.html#time 的「工時報表」；index.html#search 的「工時分析」
- 問題：相同概念跨頁換名稱, 容易被當成不同功能
- 建議：產品內統一「工作空間」「工時報表」, 管理頁若保留較短名稱需在導覽表註明。任務／卡片則按集合與單筆語意使用

### S03 平台數字與圖表修正細節

- 位置：auth-admin.html#admin；shots/auth-admin-admin-1440.png
- 問題：帳號／工作空間總數缺快照時間, 活躍數沒有下鑽；明細的 12/3（三）不符合 2026 年日期。僅用分母不能自動讓每個大數字具有行動價值
- 建議：總數縮成摘要表, 加截至時間與列表入口；近 7／30 日列明起訖日期；用同一份日期產生星期。成功寫入圖已有零基線、單位與明細可保留

### S04 前期比較採用前先確認資料能力

- 位置：workspace.html#time、#time-members、#time-projects、#time-trend
- 問題：本期與前期合計各為 1,440／1,200 分鐘且趨勢加總一致, 這點可保留；但固定「前週同星期」不能涵蓋任意日期窗, 各頁重複長篇口徑也擠壓內容
- 建議：定義等長前期對齊方式與權限變動時的說明；沒有前期資料顯示無資料, 不當 0。口徑摘要共用一行, 詳細規則展開；不要為保留表格硬新增後端尚未確認的比較承諾

### S05 個人頁的密度與選取狀態

- 位置：personal.html#inbox、#notes；shots/personal-inbox-1440.png、personal-notes-390.png
- 問題：通知三筆佔用很長的垂直空間, 任務／紙條按鈕缺明確目前選取標記；手機紙條先展示完整名單再編輯, 多筆時操作區會被推很遠
- 建議：通知使用更緊湊的兩行列, 分頁加選取狀態；手機點紙條後進內容, 保留返回名單, 而非把所有名單永遠堆在內容前

### S06 邀請示範資料與入口

- 位置：auth-admin.html#invite（7 位成員）、#invite/full；workspace.html#ws-members/full
- 問題：正常邀請範例用 7 位成員容易讓人以為能超過 5 位；額滿時「通知 周小敏」下一步也未定義
- 建議：正常例用 3 / 5 位, 超額另畫既有超額情境。保留額滿狀態：docs/project-engineering-bindings.md 已明定最多 5 位有效成員, 不採 notes-auth-admin.md「若無上限就刪掉」的待決假設；額滿入口提供聯絡方式或說明, 不假裝已發通知

### S07 破壞性確認元件規則需一致

- 位置：auth-admin.html#tokens/revoke；workspace.html#ws-members/revoke；kit.html#dialog
- 問題：邀請撤回要求姓名確認, Token 撤銷只有按鈕, 與 README「破壞性操作輸入名稱或代號」不一致
- 建議：先定義撤回／撤銷是否都需要輸入確認, 再統一套用；若保留例外需修改規範, 不以各頁自行決定

## 主張提升到 shared/ 的共用元件

1. **標題列檢視切換**：統一 picker、選取狀態與手機換行, 先處理 M07 再搬共用, 不把第二層導覽現況直接定成標準
2. **報表篩選與已套用摘要**：草稿／已套用條件、匯出前確認、完整日期顯示、口徑摘要；空白狀態仍能篩選
3. **可轉手機清單的資料表**：欄位 data-label、數字對齊、分頁與空白區域；desktop 保持緊湊列高
4. **衝突與草稿比較區**：最新版／我的草稿／差異／重做入口, 不只共用一句「草稿已保留」
5. **權限操作外框**：可讀、可寫、唯讀、無權限各自控制標題動作與內容, 避免以按鈕文字正則猜哪些是寫入（project.html 的 onShow 目前採此方式）
6. **通知列與未讀計數**：已讀／未讀、兩種分頁、來源不可見、標為已讀後保留歷史, 由共同狀態更新頁內與工具列
7. **對話框行為**：名稱確認、送出中、欄位錯誤、焦點進出、Esc／關閉與未儲存離開確認；帳戶、附件、匯出採相同手機底部樣式
8. **直接標籤長條與統計註記**：單位、分母、起訖期間與無資料表示；不提升各頁尚未確認的比較政策或合成資料

## 給整合成員

先補 M01–M06 的能力、恢復入口與草稿／權限問題, 再收斂導覽及完成其餘覆蓋。M07 的導覽例外、S04 的前期比較與 S07 的確認強度要在三方意見合併時明確決策。保留 project 手機甘特日期清單、工時各筆去重與通知紀錄／個人收件匣分流

這次只新增本意見檔, 沒有修改 HTML、shared、screens、截圖或產品程式, 沒有 commit。設計稿整合後仍須等待 Josh 指令才開始正式改版
