// 明確收錄與 Epic 動態展開分開保存, 同一 Issue 只出現一次
export function includedIssues(board, issues) {
  if (!board) return [];
  const candidates = issues.filter(issue => issue.projectId === board.projectId);
  if (board.isDefault) return candidates;
  const selected = new Set(board.selectedIssueIds);
  const epics = new Set(candidates.filter(issue => issue.type === 'epic' && selected.has(issue.id)).map(issue => issue.id));
  return candidates.filter(issue => selected.has(issue.id) || (issue.type !== 'epic' && epics.has(issue.epicId)));
}
export function boardCount(board, issues) {
  return includedIssues(board, issues).length;
}
// 只有狀態 type closed 算已完成, 不依顯示名稱
export function boardClosedCount(board, issues) {
  return includedIssues(board, issues).filter(issue => issue.state === 'closed').length;
}

/** 負責人分組只排列既有顯示集合, 不改卡片欄位或輸入順序。 */
export function assigneeLanes(issues, members, wip, unassigned) {
  const names = new Map(members.map(member => [member.id, member.name]));
  const groups = new Map();
  const ensure = (id, name) => { if (!groups.has(id)) groups.set(id, { id: `assignee:${id}`, memberId: id, label: name || names.get(id) || unassigned, issues: [], wip: 0 }); return groups.get(id); };
  ensure('', unassigned);
  for (const issue of issues) ensure(issue.assignee || '', issue.assignee ? issue.assigneeName || names.get(issue.assignee) : unassigned).issues.push(issue);
  for (const row of wip) ensure(row.memberId, row.memberId ? row.memberName || names.get(row.memberId) : unassigned).wip = row.count;
  return [...groups.values()].sort((a, b) => !a.memberId ? 1 : !b.memberId ? -1 : a.label.localeCompare(b.label) || a.memberId.localeCompare(b.memberId));
}
/** 拖曳負責人泳道不等同改派；相同組只沿用原狀態移動。 */
export function sameAssigneeLane(issue, memberId) { return (issue.assignee || '') === memberId; }
