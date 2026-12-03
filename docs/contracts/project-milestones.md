# 里程碑與專案封存

TT-195：里程碑屬於專案, 有名稱（80 字）、目標日（可空）、狀態 active／completed、revision。最多 100 個有效里程碑, 列表分頁最多 100 筆, 以單一 SQL 聚合進度；總卡數包含 Task／Bug／Epic 各卡一次, closed 卡數／總卡數, 無卡為 0%。不自動改卡片狀態, completed 也不等同發版或部署。

卡片最多掛一個同專案有效里程碑, milestoneId 空字串表示未設定。改掛走既有卡片 revision、歷史、Session／PAT 寫入用例。有卡片使用的里程碑不能刪除, 需先移走卡片；刪除保留 tombstone 供重播, 不改既有卡片。

專案 archivedAt 有值時為唯讀, 資料、卡號及連結保留；預設仍列出以便讀取歷史。封存／還原需要 workspace.update 和專案讀權, 走 revision／requestId, 不刪除資料。專案內容寫入由 ProjectAccess 與 ProjectReadService 的共同寫入 permission 門檻回 PROJECT_ARCHIVED（409）, 包含 RPC／PAT、批次、工時、看板、成員、標籤、附件、通知設定、範本與里程碑。追蹤切換另檢查封存；個人收件匣已讀屬個人狀態, 允許操作。還原是唯一允許的專案管理變更。重播前仍檢查封存資格。

只新增 milestones 空表、projects.archived_at 與 issues.milestone_public_id nullable 欄位, 不 backfill。正式 migration 未執行；發布前需在隔離副本完成 up／down／up 與完整驗收。PAT 新增只讀里程碑列表, 卡片列表／詳細／增量及寫入欄位加入 milestoneId；OpenAPI 0.30.0。
