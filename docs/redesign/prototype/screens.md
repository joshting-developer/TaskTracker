# 畫面清冊

由各 HTML 的 `<script id="screens">` 整理；每個畫面都截 1440／768／390（`index#board-mini` 只截 1440）。截圖連結見 [../comparison.md](../comparison.md), 規則見 [README](README.md)。

| 頁面 | 檔案 | 畫面 id |
| --- | --- | --- |
| `/、/about、/features/*` 公開介紹與功能頁 | `auth-admin.html` | `landing`、`features`、`features-notes`、`features-time`、`features-api` |
| `/login、/app/（未登入）` 登入、註冊、啟用 | `auth-admin.html` | `login`、`login-error`、`login-unverified`、`login-invite`、`login-loading`、`signup`、`signup-error`、`signup-invite-only`、`signup-loading`、`activate`、`activate-failed`、`activate-token`、`activate-loading`、`activate-expired` |
| 密碼恢復／重設 | `auth-admin.html` | `recover`、`recover-sent`、`reset`、`reset-expired`、`reset-done` |
| `#/invite` 工作空間邀請 | `auth-admin.html` | `invite`、`invite-mismatch`、`invite-expired`、`invite-full`、`invite-joined`、`invite-declined` |
| `#/` 今天（PersonalDashboard）與搜尋 | `index.html` | `home`、`home-widgets`、`home-empty`、`home-loading`、`home-error`、`search`、`search-empty` |
| `#/projects` 專案目錄 | `project.html` | `projects`、`projects-empty`、`projects-loading`、`projects-error`、`projects-create` |
| `#/notes` 紙條 | `personal.html` | `notes`、`notes-empty`、`notes-loading`、`notes-error`、`notes-convert`、`notes-handoff`、`notes-new`、`notes-done`、`notes-converted`、`notes-handedoff`、`notes-returned`、`notes-conflict`、`notes-forbidden` |
| 鈴鐺／收件匣與個人通知設定 | `personal.html` | `inbox`、`inbox-empty`、`inbox-loading`、`inbox-error`、`inbox-forbidden`、`inbox-notes`、`inbox-unread`、`inbox-allread`、`notify-settings`、`notify-settings-conflict`、`notify-settings-error` |
| `#/projects/<id>` 任務清單 | `index.html` | `list`、`listmenu`、`listsel`、`list-empty`、`list-loading`、`list-error`、`list-readonly`、`list-conflict` |
| `?scope=mine` 我的任務 | `index.html` | `list-mine` |
| `#/projects/<id>/boards` 看板列表 | `project.html` | `boards`、`boards-empty`、`boards-loading`、`boards-error`、`boards-readonly` |
| `#/projects/<id>/board` 看板 | `index.html` | `board`、`board-mini`、`boardmenu`、`boardlanes`、`board-filtered`、`board-empty`、`board-loading`、`board-error`、`board-conflict`、`board-readonly` |
| IssuePanel 看板上的卡片預覽 | `index.html` | `peek`、`peek-conflict`、`peek-forbidden` |
| IssueDetail 卡片完整頁與附件／工時彈窗 | `project.html` | `issue-full`、`issue-full-loading`、`issue-full-error`、`issue-full-conflict`、`issue-full-forbidden`、`issue-full-readonly`、`issue-full-attach`、`issue-full-attach-error`、`issue-full-uploading`、`issue-full-time`、`issue-full-time-error`、`issue-full-time-conflict`、`issue-full-edit`、`issue-full-delete`、`issue-full-diff` |
| `#/projects/<id>/time` 工時日曆 | `project.html` | `time-calendar`、`time-calendar-empty`、`time-calendar-loading`、`time-calendar-error`、`time-calendar-readonly`、`time-calendar-day` |
| `#/projects/<id>/schedule` 週時程 | `project.html` | `schedule`、`schedule-empty`、`schedule-loading`、`schedule-error`、`schedule-unscheduled` |
| `#/projects/<id>/people` 依成員時程 | `project.html` | `schedule-people`、`schedule-people-empty`、`schedule-people-unscheduled` |
| `#/projects/<id>/gantt` 甘特圖（手機為日期清單） | `project.html` | `schedule-gantt`、`schedule-gantt-empty`、`schedule-gantt-unscheduled` |
| `#/projects/<id>/settings` 專案設定 | `project.html` | `settings`、`settings-conflict`、`settings-readonly`、`settings-statuses`、`settings-statuses-conflict`、`settings-statuses-readonly`、`settings-notify`、`settings-notify-conflict`、`settings-notify-readonly`、`settings-archive`、`settings-archive-conflict`、`settings-archive-readonly`、`settings-archive-confirm`、`settings-archive-restore`、`settings-statuses-diff` |
| `#/projects/<id>/members` 專案成員 | `project.html` | `members`、`members-empty`、`members-loading`、`members-error`、`members-conflict`、`members-readonly`、`members-invite`、`members-remove`、`members-role`、`members-diff` |
| `#/projects/<id>/tags` 標籤 | `project.html` | `tags`、`tags-empty`、`tags-loading`、`tags-error`、`tags-conflict`、`tags-readonly`、`tags-edit`、`tags-delete` |
| `#/projects/<id>/notifications` 通知紀錄 | `project.html` | `notify-log`、`notify-log-empty`、`notify-log-loading`、`notify-log-error` |
| `#/time-analysis` 工時報表總覽與匯出 | `workspace.html` | `time`、`time-empty`、`time-loading`、`time-error`、`time-forbidden`、`time-export`、`time-unapplied`、`time-exported`、`time-unapplied-export`、`time-applied`、`time-applied-export` |
| `#/time-analysis/members` 依成員 | `workspace.html` | `time-members`、`time-members-empty` |
| `#/time-analysis/projects` 依專案 | `workspace.html` | `time-projects`、`time-projects-empty` |
| `#/time-analysis/trend` 趨勢 | `workspace.html` | `time-trend`、`time-trend-empty` |
| `#/workspace/settings/general` 一般與寄信 | `workspace.html` | `ws-general`、`ws-general-conflict`、`ws-general-error`、`ws-general-forbidden`、`ws-general-readonly`、`ws-general-tested`、`ws-general-loading` |
| `#/workspace/settings/members` 成員與邀請 | `workspace.html` | `ws-members`、`ws-members-empty`、`ws-members-loading`、`ws-members-error`、`ws-members-conflict`、`ws-members-forbidden`、`ws-members-invite`、`ws-members-resent`、`ws-members-revoke`、`ws-members-full`、`ws-members-deactivate`、`ws-members-deactivated` |
| 帳戶選單與個人資料／語言／時區 | `auth-admin.html` | `account`、`profile`、`profile-loading`、`profile-error`、`profile-conflict` |
| 個人 API Token | `auth-admin.html` | `tokens`、`tokens-empty`、`tokens-created`、`tokens-revoke` |
| `/admin/` 登入、總覽、工作空間 | `auth-admin.html` | `admin-login`、`admin-login-error`、`admin-login-expired`、`admin`、`admin-loading`、`admin-error`、`admin-expired`、`admin-forbidden`、`admin-workspaces`、`admin-workspaces-empty`、`admin-workspaces-loading`、`admin-workspaces-error` |
| 範本、里程碑、看板設定、建立卡片 | `project.html` | `boardcfg`、`boardcfg-conflict`、`boardcfg-readonly`、`create`、`create-applied`、`create-error`、`settings-templates`、`settings-templates-empty`、`settings-templates-conflict`、`settings-templates-edit`、`settings-milestones`、`settings-milestones-empty`、`settings-milestones-conflict`、`settings-milestones-edit`、`boardcfg-manual`、`boardcfg-manual-empty`、`boardcfg-diff` |

共 236 個畫面與狀態；`kit.html` 另有 9 個元件示範。
## 外框固定入口

主選單、標題列與帳戶入口會連到這些畫面：`index.html#home`、`#list`、`#board`、`#search`；`project.html#projects`、`#schedule`、`#create`；`workspace.html#time`、`#ws-general`；`personal.html#inbox`、`#notes`；`auth-admin.html#account`。

## 製作分工（已完成）

| 檔案 | 首稿 | 整合修改 |
| --- | --- | --- |
| `index.html` | a6 原稿；狀態、預覽、搜尋由成員 3 補 | 移除重複的卡片頁與設定頁、看板篩選、唯讀、小工具管理 |
| `project.html` | 成員 1（Codex） | 看板設定條件與手動收錄、WIP 口徑、各資源衝突文案、時程檢視選單 |
| `personal.html` | 成員 2（Codex） | 收件匣卡號與全部已讀、紙條完整流程、拿掉第二層導覽 |
| `workspace.html` | 成員 2（Codex） | 檢視選單、篩選與空白、匯出套用狀態、SMTP 與成員管理補齊 |
| `auth-admin.html` | 成員 3（Claude Code） | 送出中狀態、功能頁四主題、帳戶衝突保留草稿、邀請名額、平台總覽表格 |

審查：成員 1 寫 [discussion/codex-1.md](discussion/codex-1.md)、成員 2 寫 [discussion/codex-2.md](discussion/codex-2.md), 成員 3 整合並記錄於 [discussion/decisions.md](discussion/decisions.md)。

## 待決問題（需 Josh 或後端確認）

設計稿用到但現況未必支援, 或需要 Josh 拍板的項目：

1. **邀請改成獨立頁面**：現況是登入後的彈窗；設計稿讓未登入的人先看到工作空間與邀請者
2. **語言選單移進帳戶**：產品內頂列拿掉語言選單, 訪客頂列保留
3. **帳戶選單的「切換工作空間」**：入口位置需確認
4. **公開首頁標題**：從「專案管理平台」改成「任務、交辦與工時, 放在同一個工作空間」, 其餘沿用現行介紹頁的事實
5. **帳戶內變更密碼**：現況沒有, 只能走忘記密碼；要不要補
6. **Token 最後使用時間**：現行資料沒有, 要加需後端支援
7. **工時前期比較**：設計稿採「等長的前一段期間、同權限範圍」, 沒有前期資料顯示「無資料」。需確認後端能否對任意日期範圍提供
8. **工時趨勢**：目前是每日數值表, 是否還要零基線柱圖
9. **撤權後的通知**：設計稿整則以無權限提示取代, 不顯示原標題
10. **紙條轉成卡片後**：設計稿保留紙條但不可再編輯
11. **附件大小與格式上限**：由現行專案設定帶入, 設計稿不訂死
12. **手機卡片頁**：是否只先顯示狀態、負責人、到期日, 其他欄位收合
13. **看板手機狀態標籤**：篩選時是否也改成「本篩選 / 完整看板」（目前只有桌面欄頭這樣寫）

## 共用寫法代表的狀態

以下狀態沒有另外截圖, 沿用同檔已畫的同一套寫法：專案目錄的封存唯讀（同看板列表 `boards-readonly`）、依成員與甘特時程的載入與錯誤（同週時程 `schedule-loading`、`schedule-error`）。

## 原型的限制

- 只用 hash 切換狀態, 不接 API、不寄信、不存設定、不產出 CSV
- 寫入入口在唯讀狀態的隱藏, project 仍以按鈕文字判斷；實作時改用能力旗標, 不能當成授權驗證
- 沒有做角色實測與輔助技術驗收
