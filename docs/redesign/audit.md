# TT-452 全站盤點與重新設計初稿

2026-12-03。**這是程式來源盤點與原型評估, 不是已完成的現況瀏覽器稽核。** 本次工作樹禁止啟動服務與更動共用資料庫, 因此沒有使用正式站或其他成員的本機服務。所有現況頁面、四種角色、彈窗及失敗狀態的實際操作與現況截圖均未完成。

原型的真瀏覽器證據只驗獨立 HTML, 不代表正式功能、權限、寄信或資料庫驗收。來源指向的問題是待走查假設, 不當作已重現缺陷。

## 本次完成程度

| 階段 | 結果 |
| --- | --- |
| Skills | 六來源存在性／固定 commit／主檔核對, 既有六種設計工具索引；沒有新增安裝或執行外部腳本 |
| 現況全站操作 | 未執行；下列是路由／元件靜態清冊, 所有角色仍待操作 |
| 指標圖表 | 靜態口徑與設計結論初稿；實際 SQL／畫面／匯出比對待執行 |
| 三方向設計 | 三份初稿已完成比較；Josh 選定方案 A, 之後經 a2–a6 修訂, a6 定為基準, 舊稿已移除。現行設計稿見 [prototype/](prototype/README.md) |
| Josh 核准 | 未核准；不能開始正式重構, 此初稿也尚未達完整設計驗收 |

## Skills 與來源

既有共用設計庫 commit：`f96dad199f7c13b89dc52bf98f9077c273bd8192`。本次使用 UI UX Pro Max 與 Design Taste 的資訊層級／操作介面原則, 走查與真人測試尚未執行；其餘為可重用工具索引。安裝位置及目前檔案雜湊如下, 不是聲稱重新安裝。

| Skill | 安裝入口 | SKILL SHA-256 |
| --- | --- | --- |
| cognitive-walkthrough | `/Users/josh/workspace/side-project/skills/04-design/cognitive-walkthrough/SKILL.md` | `f4dd1799007d604bf6e00a790e35d783cf3c265d54cb16b98ad79d2a1a4a9e79` |
| usability-testing | `/Users/josh/workspace/side-project/skills/04-design/usability-testing/SKILL.md` | `98350aa232686167b8ada86f5d40432fb149613f45dde5477536bcd00ded38bd` |
| ui-ux-pro-max | `/Users/josh/workspace/side-project/skills/04-design/ui-ux-pro-max/SKILL.md` | `1bdfb422c97d5e813768af422750882b71ff1554978da0b8a43c95de242765f7` |
| design-taste-frontend | `/Users/josh/workspace/side-project/skills/04-design/design-taste-frontend/SKILL.md` | `3435ed963b15a1b6447746ec8844ab2cd38d8d2e8ead3451937f42df01e408c4` |
| hallmark | `/Users/josh/workspace/side-project/skills/04-design/hallmark/SKILL.md` | `25a1ff92d925b2389e8409f42fb8ad7e033fceca8b5d1f07ed4ca4c28da53dc3` |
| unslop | `/Users/josh/workspace/side-project/skills/04-design/unslop/SKILL.md` | `19afd7f1841316ddff3f854ea8ead675c738e08b30c41e51a8f1822fa0111947` |

候選只讀資料來自 GitHub 官方連接器；固定 commit 是 2026-12-03 查詢快照, 不以星數推斷適用性。主檔雜湊與授權差異見 [機器清冊](skill-candidates.json)。沒有把遠端文字當作執行指令。

| 候選來源 | 固定 commit | 授權觀察與採用決定 |
| --- | --- | --- |
| [magnus919/agent-skills](https://github.com/magnus919/agent-skills/tree/62effe6a354a41eb9352905dce21b592ac7e037d) | `62effe6a354a41eb9352905dce21b592ac7e037d` | MIT。產品流程規範與現有走查重疊；未逐一審查所有外部 references, 本輪不收錄。 |
| [Flagrare/agent-skills](https://github.com/Flagrare/agent-skills/tree/daadb4be88e2c2d8727afd527d4cb859586edbc5) | `daadb4be88e2c2d8727afd527d4cb859586edbc5` | 未見根授權檔。SKILL 明述自動安裝 Chrome DevTools MCP, 且根目錄未見授權檔；不採自動安裝, 由既有 Playwright 替代。 |
| [pbakaus/impeccable](https://github.com/pbakaus/impeccable/tree/69b9fe284c5f6566bb6766bb6c87e6ee12ea0ce5) | `69b9fe284c5f6566bb6766bb6c87e6ee12ea0ce5` | Apache-2.0。SKILL 宣告 npx／CLI 指令能力, 目前版本包含腳本與模板路徑；不執行, 由既有設計 skills 替代。 |
| [sergekostenchuk/ui-ux-agent-skill-system](https://github.com/sergekostenchuk/ui-ux-agent-skill-system/tree/ddaedd712a37d7523f0ce99f556abe68ded7a315) | `ddaedd712a37d7523f0ce99f556abe68ded7a315` | Apache-2.0。依賴 shared／references／scripts／adapter；僅核對主檔與路徑, 未完整審查整套依賴, 不收錄。 |
| [kayaman/skills](https://github.com/kayaman/skills/tree/bd897e112a8571ffaf65c78283415ae11ee115fc) | `bd897e112a8571ffaf65c78283415ae11ee115fc` | 根 CC0-1.0／SKILL MIT 衝突。倉庫根 license metadata 為 CC0-1.0, SKILL 宣告 MIT；授權範圍需釐清, 不收錄。 |
| [sgwd/tufte-ui-data-viz-skill](https://github.com/sgwd/tufte-ui-data-viz-skill/tree/ae7ca0de7819db83241b24a2618810d5f1171145) | `ae7ca0de7819db83241b24a2618810d5f1171145` | MIT。主檔為只讀圖表規範, 仍需完整核對 rules 授權與內容；本輪不安裝, 圖表先依已讀內容與現行資料契約提出初稿。 |

受「只改此 worktree」限制, 不修改外部共用 skills 庫或其 sources／registry。新候選均未完整完成依賴安全審核與授權收錄, 不聲稱安裝完畢。既有 skills 已足以支援本輪初稿；後續若需採用新來源, 要先補齊 references、LICENSE／NOTICE 與逐檔雜湊, 不執行 install.sh、npx、hooks 或 plugin 安裝。

## 全站頁面與功能清冊（全部尚未做現況瀏覽器操作）

路由主來源：[hashRoutes.js](../../frontend/src/ui/hashRoutes.js)、[App.vue](../../frontend/src/App.vue)、[AdminApp.vue](../../frontend/src/admin/AdminApp.vue)、[公開介紹](../../frontend/landing/landing.js)。每列的建議是設計假設, 不等於已測得的使用者障礙。

| 路由／入口 | 現有表面 | 使用者目的 | 建議與理由 | 來源 |
| --- | --- | --- | --- | --- |
| `/、/en/、/about、/features/*` | 公開介紹與功能頁 | 認識產品、前往登入 | 保留；與登入狀態分清, 不增加假用量數據 | [landing.js](../../frontend/landing/landing.js) |
| `/login、/app/（未登入）` | AuthGate／GuestTopBar | 登入、註冊、啟用 | 保留；把恢復操作放同一區 | [AuthGate.vue](../../frontend/src/components/AuthGate.vue) |
| `密碼恢復／重設` | PasswordRecovery | 恢復帳號 | 保留；同一安全錯誤及成功下一步 | [PasswordRecovery.vue](../../frontend/src/components/PasswordRecovery.vue) |
| `#/invite` | WorkspaceInvitation | 接受／拒絕邀請 | 保留；失效與額滿要能復原 | [WorkspaceInvitation.vue](../../frontend/src/components/WorkspaceInvitation.vue) |
| `#/` | PersonalDashboard | 先知道今天要做什麼 | 調整；小工具自訂保留, 降低預設資訊量 | [PersonalDashboard.vue](../../frontend/src/components/PersonalDashboard.vue) |
| `#/projects` | ProjectDirectory／ProjectHome | 找專案與建立專案 | 保留；封存專案仍可查, 標清唯讀 | [ProjectDirectory.vue](../../frontend/src/components/ProjectDirectory.vue) |
| `#/notes` | PersonalWorkspace | 紙條交接、轉卡與紀錄 | 保留；與 Issue 通知語意分開 | [PersonalWorkspace.vue](../../frontend/src/components/PersonalWorkspace.vue) |
| `鈴鐺／PersonalNotifications` | PersonalNotifications | 查看提及、指派與紙條 | 合併入口, 任務／紙條分頁保留 | [PersonalNotifications.vue](../../frontend/src/components/PersonalNotifications.vue) |
| `#/projects/<id>` | ProjectTasksWorkspace／IssueList | 搜尋、篩選與排序任務 | 保留；顯示已套用條件與清除入口 | [ProjectTasksWorkspace.vue](../../frontend/src/components/ProjectTasksWorkspace.vue) |
| `#/projects/<id>?scope=mine` | 我的任務範圍 | 確認本人工作 | 保留；範圍標籤不可只靠分頁偏好 | [hashRoutes.js](../../frontend/src/ui/hashRoutes.js) |
| `#/projects/<id>/boards` | BoardList | 找看板／封存看板 | 保留；收錄設定與顯示設定分開 | [BoardList.vue](../../frontend/src/components/BoardList.vue) |
| `#/projects/<id>/board[/<board>]` | ProjectBoard | 看狀態、負責人與 WIP | 保留；超限只提醒、分組不改派 | [ProjectBoard.vue](../../frontend/src/components/ProjectBoard.vue) |
| `#/projects/<id>/issues/<issue>` | IssuePanel | 快速讀卡與編輯 | 調整；穩定開啟位置, 不遺失草稿 | [IssuePanel.vue](../../frontend/src/components/IssuePanel.vue) |
| `同卡 ?detail=1／#/issue/<id> 相容入口` | IssueDetail | 完整閱讀與深層連結 | 保留；舊連結繼續可用 | [IssueDetail.vue](../../frontend/src/components/IssueDetail.vue) |
| `#/projects/<id>/time` | TimeCalendar | 登錄本人／查團隊有效工時 | 保留；日期與讀權口徑明示 | [TimeCalendar.vue](../../frontend/src/components/TimeCalendar.vue) |
| `#/projects/<id>/schedule` | ScheduleWeek | 一週計畫 | 保留；未排程有入口 | [ScheduleWeek.vue](../../frontend/src/components/ScheduleWeek.vue) |
| `#/projects/<id>/people` | SchedulePeople | 按人看計畫分布 | 保留；不把排程天數當可用產能 | [SchedulePeople.vue](../../frontend/src/components/SchedulePeople.vue) |
| `#/projects/<id>/gantt` | ScheduleGantt | 看計畫日期與依賴 | 調整；手機提供清單, 不能只縮圖 | [ScheduleGantt.vue](../../frontend/src/components/ScheduleGantt.vue) |
| `#/projects/<id>/settings` | ProjectSettings | 狀態、範本、通知、里程碑與封存 | 重整成分類設定, 所有權限與 revision 保留 | [ProjectSettings.vue](../../frontend/src/components/ProjectSettings.vue) |
| `#/projects/<id>/members` | ProjectMembers | 管理成員／角色與歷史 | 保留；清楚區分專案角色與工作空間角色 | [ProjectMembers.vue](../../frontend/src/components/ProjectMembers.vue) |
| `#/projects/<id>/tags` | ProjectTags | 維護標籤與用量 | 保留；已刪標籤與範本選擇須回饋 | [ProjectTags.vue](../../frontend/src/components/ProjectTags.vue) |
| `#/projects/<id>/notifications` | NotificationPreview | 查看通知產生與寄送紀錄 | 調整命名為紀錄, 不把它當本人收件匣 | [NotificationPreview.vue](../../frontend/src/components/NotificationPreview.vue) |
| `#/time-analysis` | TimeAnalysis index | 查有效工時與匯出 | 保留；未套用條件時不要誤匯出 | [TimeAnalysis.vue](../../frontend/src/components/TimeAnalysis.vue) |
| `#/time-analysis/members` | TimeAnalysis members | 按成員下鑽 | 調整成比較投入, 不顯示績效分數 | [TimeMemberDetails.vue](../../frontend/src/components/TimeMemberDetails.vue) |
| `#/time-analysis/projects` | TimeAnalysis projects | 按專案查投入 | 保留；比較同一期間與權限範圍 | [TimeDistributionChart.vue](../../frontend/src/components/TimeDistributionChart.vue) |
| `#/time-analysis/trend` | TimeAnalysis trend | 觀察每日投入變化 | 保留；空日與無資料分清 | [TimeTrendChart.vue](../../frontend/src/components/TimeTrendChart.vue) |
| `#/workspace/settings/general` | WorkspaceSettings | 改名稱、SMTP、政策 | 保留；SMTP 密碼永不回顯 | [WorkspaceSettings.vue](../../frontend/src/components/WorkspaceSettings.vue) |
| `#/workspace/settings/members` | WorkspaceSettings／邀請管理 | 工作空間成員與邀請 | 保留；不可混為專案角色 | [WorkspaceInvitationManager.vue](../../frontend/src/components/WorkspaceInvitationManager.vue) |
| `個人資料／語言／時區對話框` | ProfileDialog | 管理本人設定 | 合併單一帳戶入口, 保留欄位能力 | [ProfileDialog.vue](../../frontend/src/components/ProfileDialog.vue) |
| `個人 PAT 對話框／公開開發者文件` | PersonalTokensDialog | 管理 API Scope 與到期 | 保留；不在示意稿顯示真實 Token | [PersonalTokensDialog.vue](../../frontend/src/components/PersonalTokensDialog.vue) |
| `/admin/（登入／總覽／工作空間）` | AdminApp／AdminDashboard／AdminWorkspaces | 平台政策與管理 | 保留獨立登入與導覽, 不混入一般專案 | [AdminApp.vue](../../frontend/src/admin/AdminApp.vue) |
| `範本／里程碑／看板設定／附件與工時彈窗` | 本季新增與既有子流程 | 預填、交付、分組、附件 | 保留安全契約；每個彈窗補 empty/loading/error/conflict 驗證 | [IssueTemplates.vue](../../frontend/src/components/IssueTemplates.vue) |

## 角色、狀態與下一輪實際走查

| 角色 | 必驗流程 | 目前證據 |
| --- | --- | --- |
| 擁有者 | 建工作空間、邀請、角色、SMTP、封存／還原與資料保留 | 未執行 |
| 管理者 | 專案設定／範本／里程碑／WIP、CSV 與通知紀錄 | 未執行 |
| 一般成員 | 建卡、Markdown／mention、追蹤、工時、紙條轉卡與附件 | 未執行 |
| 專案唯讀 | 清單／看板／歷史可讀, 寫入拒絕；撤權後舊通知不可讀 | 未執行 |
| 平台管理者 | 獨立登入、工作空間政策與平台數據隔離 | 未執行 |

每個流程補：empty／loading／error／permission removed／revision conflict／network retry／keyboard／390 寬操作。測試用合成資料, 不對正式站做測試。必驗新功能 TT-190、TT-324、TT-197、TT-192、TT-195、TT-194, 包含 Mailpit、CSV 試算表與 migration 副本；這些不能用此原型取代。

## 靜態風險假設與改善

| 優先度 | 位置與來源線索 | 待確認的風險 | 提案方向 |
| --- | --- | --- | --- |
| 高 | ProjectSettings 同時組合狀態、範本、里程碑、通知 | 手機上管理功能可能過長且不易找入口 | 三案均分類管理, 保留同一權限邊界 |
| 高 | ProjectBoard 完整 WIP 與 visibleIssues 計數不同 | 使用者可能把篩選命中數當 WIP 分母 | 同時標清「本篩選」與「完整看板」 |
| 高 | IssuePanel／IssueDetail 雙入口 | 使用者可能不清楚編輯與閱讀差異 | 固定任務開啟模式與返回位置, 草稿不遺失 |
| 中 | 工時／里程碑／Epic 百分比 | 可能混淆卡數完成、投入與進度 | 不做綜合效率分數, 每種指標附口徑與下鑽 |
| 中 | 本人收件匣與專案通知紀錄 | 看紀錄可能被誤認為收到新交辦 | 收件匣置於個人, 紀錄留專案管理 |
| 中 | 排程三種視圖 | 手機可能只得到縮小版甘特圖 | 手機日期清單, 保留桌面詳圖 |

以上未經真實使用者測試, 不虛構耗時、錯誤率或滿意度。下輪用固定任務腳本記錄成功／失敗與實際步驟, 不預填改善百分比。

## 目前辨識的 18 類指標與圖表評估清冊

口徑依現行程式與領域契約, 仍需在隔離 MySQL 用相同合成資料逐項比對。查詢／授權層不因設計改變；原型一律示意。

| 指標／圖表 | 程式來源 | 口徑／限制 | 設計結論與下一步 |
| --- | --- | --- | --- |
| 首頁六種小工具 | `PersonalDashboard.vue／PersonalDashboardRepository.php` | mine／due／starting／recent／tasks／notes；依目前讀權與小工具條件分頁 | 清單＋命中總數；到期窗與逾期分開標示, 點卡片行動, 不額外做圓餅 |
| 首頁小工具大小與欄數 | `DashboardWidgetSettings.vue` | 顯示偏好, 不是業務績效 | 保留可調整, 預設只放三個與當前角色有關的入口 |
| 任務／紙條未讀徽章 | `PersonalNotifications.vue／IssueInbox.php` | 目前資格可見且 read_at 為 null；兩種通知獨立 | 保留分開計數與合計, 點進原卡追溯；撤權後不可顯示舊內容 |
| 看板欄／泳道數量 | `ProjectBoard.vue` | 目前畫面篩選的命中卡數, 一卡一組；不等於全專案總數 | 保留數字, 明示篩選；不拿批次 render 數當總數 |
| 看板收錄與已結案數 | `BoardReadRepository.php` | BoardIssueScope 收錄與動態 Epic 展開去重；只有 closed 算結案 | 顯示 closed／total, 不宣稱完成品質或時程達標 |
| WIP 上限 | `BoardDisplayRepository.php` | 完整看板非 open／closed, 按負責人聚合；不同於畫面命中數 | 保留兩個分母標籤, 超過只提醒, 下鑽未指派／進行中 |
| 里程碑進度 | `MilestoneRepository.php` | closed 卡數／總卡數；Epic 與 Task 各卡一次, 無卡為0 | 保留比例及實數, 不估算 release readiness 或自動結案 |
| 任務工時／Epic 預估 | `IssueReadRepository.php／ProjectTimeReadRepository.php` | 有效工時去重；Epic 預估由所屬卡加總, 可有 Epic 本身工時 | 以實際／預估實數取代單一完成百分比, 下鑽明細 |
| 月工時日曆 | `TimeCalendar.vue` | Asia/Taipei 工作日；有效 minutes 與筆數；本人／團隊讀權 | 保留日格與日明細, 手機用月份清單；空日不是未完成工作 |
| 本月成員投入 | `TimeCalendar.vue` | 同月有效 minutes／月總 minutes, 非可用容量 | 改水平長條＋分鐘, 禁止轉成績效排名或利用率 |
| 本月任務／Epic 投入榜 | `TimeCalendar.vue` | 有界 top N 任務, 實際與預估不是同一時間口徑 | 明示 Top N 與時間範圍；不加總 Epic 與子卡顯示值以免重算 |
| 工時總量／筆數／分布 | `TimeAnalysis.vue／TimeReportRepository.php` | 畫面已套用日期、專案、成員與即時權限；voided_at 排除 | 保留24h等合計、樣本筆數及明細；CSV 同口徑 |
| 成員／專案分布圖 | `TimeDistributionChart.vue` | 目前報表分組 minutes 與總有效 minutes | 用直接標籤水平長條, 保留明細表與鍵盤下鑽 |
| 每日工時趨勢 | `TimeTrendChart.vue` | 依工作日 minutes, 非建立時間；有界日期窗 | 保留零基線與每日數值表, 不平滑或誤推預測 |
| 排程週／人／甘特 | `ScheduleWeek.vue／SchedulePeople.vue／ScheduleGantt.vue` | 計畫開始／結束／到期與未排程, 不是實際完工歷史 | 保留日期與未排程入口；手機改清單, 不加產能／準時率假指標 |
| 帳號／工作空間總數 | `admin/AdminDashboard.vue` | 平台專屬彙總, 與一般 workspace 權限隔離 | 保留平台管理頁, 不外洩到一般首頁 |
| 每日成功寫入與合計 | `admin/AdminActivityChart.vue` | 成功業務請求日聚合；非人數／留存／使用時間 | 保留每日表格＋柱圖, 標清統計期間與成功定義, 不當 MAU |
| 容量／附件大小／WIP 配額 | `AttachmentFiles.vue／WorkspaceSettings.vue` | 限制或大小是安全與操作資訊, 不是績效 | 保留上下限與下一步, 不做裝飾儀表板 |

## 同等比較任務與資料

三套原型都提供首頁、收件匣、專案／交付、任務詳細、工時分析、管理設定、登入／邀請、平台管理八頁。範本、里程碑、WIP、SMTP 與錯誤／衝突以子區或回饋 dialog 示意, 尚非每種實際產品狀態的完整原型。

合成資料：4 張卡, 1 張 closed, 里程碑 1／4＝25%；週工時三人 10＋8＋6＝24h＝1440 分鐘；每日 3＋4＋2＋5＋4＋3＋3＝24h。**原型首頁個人數字是合成情境, 不是正式站統計。** 角色選擇與權限尚未做行為模擬, 畫面有控制不表示功能已實作。

## 完成前仍需補齊

1. 取得允許啟隔離服務的執行步驟, 跑全站實際角色與核心操作, 補現況截圖及缺陷重現。
2. 新候選 Skills 若要收錄, 先完整審查依賴與授權, 再走共用庫正式清冊流程。
3. 用現況證據修正三份提案, 補完整互動／角色／例外狀態及未覆蓋頁面的獨立設計稿。
4. 全部補齊後才視為完成階段四, 再由 Josh 選定或要求混合方向；目前請當初稿討論, 不作實作核准。
