# 看板分組與 WIP 提醒

TT-194：看板顯示設定屬於專案內的看板, 包含 group（type／epic／none／assignee）與 wipLimit（0 關閉, 1–500）。Default 使用專案內的 default key。設定採獨立 revision, 與收錄／名稱版本分開, 避免更新顯示時覆蓋收錄設定。只有 board.manage 可修改, issue.read 可讀；封存專案禁止寫入。Session API 不擴充 PAT。

依負責人分組以目前已載入且通過篩選的卡片為顯示集合, 另設未指派組, 不改 assignee。跨負責人組拖曳拒絕, 同組仍能改狀態／排序；排序沿用 TT-428, 不新增第二套位置。觸控及鍵盤沿用同組上／下移, 每組都可收合, 收合／密度仍屬個人本機偏好。

WIP 指已收錄於此看板且狀態不是 open／closed 的卡片, Epic 也按卡片計一次, 用同一上限套用每個負責人組。後端沿用 BoardIssueScope 先限定看板與租戶, 一次 SQL 聚合, 不受畫面篩選或分批渲染影響。回傳最多 100 個承辦人組, 超過明確拒絕而不截斷。顯示當前篩選命中數與完整看板 WIP, 超過只提醒, 不擋改狀態或排序。

新增 board_display_settings 空表, 不修改舊看板或卡片；舊本機 group 不再覆蓋共享看板設定。GET ／ PUT `/api/v1/projects/{project}/boards/{board}/display-settings` 使用既有交易、CSRF、revision 與 receipt；設定變動納入看板 version, 背景輪詢會重新載入。migration 未套用, 正式發布前仍需隔離副本往返驗證。

TT-422 於本次讀取仍為 deferred, 保留「暫不執行」限制, 未領取或實作自訂區塊。
