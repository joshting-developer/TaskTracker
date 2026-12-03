import { moveBoardCard, changeBoardCardStateInDetail } from './board-actions.js';
import assert from 'node:assert/strict';
import { mkdirSync, writeFileSync } from 'node:fs';
import { createServer, preview } from 'vite';
import { chromium } from 'playwright';
if (!process.env.E2E_API_URL) throw new Error('請設定隔離E2E_API_URL，不可使用業務資料庫');
const before = process.env.E2E_BEFORE === '1', built = process.env.E2E_PREVIEW === '1';
const artifacts = `artifacts/board-ux-${before ? 'before' : 'after'}`;
mkdirSync(artifacts, { recursive: true });
const port = Number(process.env.E2E_FRONTEND_PORT || 5175);
const base = `http://127.0.0.1:${port}`;
let server, browser;
async function waitDisplay(page) { await page.waitForFunction(() => { const select = document.querySelector('[aria-label="看板泳道"]'); return select && !select.disabled; }); }
async function saveDisplay(page) { await Promise.all([page.waitForResponse(response => response.url().endsWith('/display-settings') && response.request().method() === 'PUT' && response.ok()), page.getByRole('button', { name: '儲存看板顯示設定', exact: true }).click()]); }
async function call(page, operation, input = {}, group = 'rpc') {
  return page.evaluate(async ({ operation, input, group }) => {
    const { csrfToken } = await (await fetch('/api/csrf-cookie')).json();
    const response = await fetch(`/api/${group}/${operation}`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }, body: JSON.stringify(input) });
    const result = await response.json(); if (!result.ok) throw new Error(result.error?.message); if (result.data?.verificationRequired) { const csrf = await (await fetch('/api/csrf-cookie')).json(); const verified = await fetch('/api/auth/verify-email', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf.csrfToken }, body: JSON.stringify({ code: 'local666' }) }); if (!verified.ok) throw new Error('Fixture email verification failed'); result.data = (await verified.json()).data; } return result.data;
  }, { operation, input, group });
}
try {
  const config = { host: '127.0.0.1', port, strictPort: true, proxy: { '/api': process.env.E2E_API_URL } };
  server = built ? await preview({ preview: config }) : await createServer({ server: config });
  if (!built) await server.listen();
  browser = await chromium.launch({ headless: true, ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH } : {}) });
  const page = await browser.newPage({ locale: 'zh-TW', viewport: { width: 1440, height: 1000 }, hasTouch: true, reducedMotion: 'reduce' });
  page.setDefaultTimeout(15000); const errors = []; page.on('pageerror', error => errors.push(error.message));
  await page.goto(`${base}/login`);
  const identity = await call(page, 'register', { name: '看板試用者', email: `board-ux-${crypto.randomUUID()}@example.test`, password: 'board-ux-test-password', workspaceName: '看板協作' }, 'auth');
  const project = await call(page, 'createProject', { name: '長期產品開發', code: 'UXBOARD', requestId: crypto.randomUUID() });
  const epic = await call(page, 'createIssue', { projectId: project.id, type: 'epic', title: '會員功能第一版', requestId: crypto.randomUUID() });
  const otherEpic = await call(page, 'createIssue', { projectId: project.id, type: 'epic', title: '下一輪交付', requestId: crypto.randomUUID() });
  const tasks = [];
  for (let i = 1; i <= 18; i++) tasks.push(await call(page, 'createIssue', { projectId: project.id, title: `執行工作 ${String(i).padStart(2, '0')}`, type: i === 2 ? 'bug' : 'task', epicId: epic.id, assignee: identity.user.id, estimateMinutes: 120, dueDate: '2026-12-10', description: i === 1 ? '這是比較卡片顯示密度的描述，預期詳細會顯示，精簡會隱藏。' : '', requestId: crypto.randomUUID() }));
  const boardUrl = `${base}/app/#/projects/${project.id}/board`;
  const key = `tasktracker-board:${identity.user.id}:${project.id}`;
  await page.goto(boardUrl); await page.reload(); await page.locator('.issue-card').first().waitFor();
  const board = page.locator('.visual-board'), first = page.locator(`[data-issue="${tasks[0].identifier}"]`);
  const measurements = [];
  for (const width of [1440, 768, 390]) {
    await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 });
    if (width === 390) await page.waitForFunction(() => document.querySelector('.sidebar').getBoundingClientRect().right <= 1);
    await page.evaluate(() => window.scrollTo(0, 0)); await page.screenshot({ path: `${artifacts}/top-${width}.png` });
    const m = await board.locator('.board-scroll').evaluate(el => ({ height: el.clientHeight, scrollHeight: el.scrollHeight, horizontal: el.scrollWidth > el.clientWidth }));
    measurements.push({ width, ...m });
    if (!before) {
      await page.locator('.board-scroll').hover({ position: { x: 80, y: 70 } });
      await page.mouse.wheel(0, 500); await page.waitForFunction(() => scrollY > 0);
      assert.ok(m.scrollHeight <= m.height + 1, '看板沒有第二層垂直捲動');
      await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
      const last = board.locator('.issue-card').last();
      const box = await last.boundingBox(); assert.ok(box.y >= 0 && box.y + box.height <= (width === 390 ? 844 : 1000), JSON.stringify(box));
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
      await page.screenshot({ path: `${artifacts}/bottom-${width}.png` });
    }
  }
  if (!before) {
    await page.setViewportSize({ width: 1440, height: 1000 });
    assert.equal(await page.getByLabel('看板泳道').inputValue(), 'type');
    assert.equal(await board.locator(`[data-issue="${epic.identifier}"]`).count(), 1, 'Default顯示Epic本身');
    assert.ok((await board.locator(`[data-issue="${epic.identifier}"] .context-hours`).innerText()).includes('36 h'), 'Epic工時／估時依所屬卡片加總');
    await page.getByRole('button', { name: '任務篩選', exact: true }).click();
    await page.getByLabel('篩選類型').selectOption('epic'); assert.equal(await board.locator('.issue-card').count(), 2);
    await page.getByLabel('篩選 Epic', {exact: true}).selectOption(epic.id); assert.equal(await board.locator('.issue-card').count(), 1);
    await page.getByRole('button', { name: '清除全部篩選', exact: true }).click();
    await page.getByRole('button', { name: '任務篩選', exact: true }).click();
    await waitDisplay(page); await page.getByLabel('看板泳道').selectOption('epic'); await saveDisplay(page); await page.reload(); await waitDisplay(page);
    assert.equal(await page.getByLabel('看板泳道').inputValue(), 'epic');
    const lane = page.getByRole('region', { name: '泳道 會員功能第一版', exact: true });
    assert.equal(await lane.locator(`[data-issue="${epic.identifier}"]`).count(), 1);
    for (const width of [1440, 390]) {
      await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 });
      if (width === 390) await page.waitForFunction(() => document.querySelector('.sidebar').getBoundingClientRect().right <= 1);
      await page.evaluate(() => scrollTo(0, 0)); await page.screenshot({ path: `${artifacts}/grouped-${width}.png` });
      assert.ok(await board.locator('.board-scroll').evaluate(el => el.scrollHeight <= el.clientHeight + 1));
    }
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.getByLabel('看板泳道').selectOption('none'); await saveDisplay(page); await page.reload(); await waitDisplay(page); assert.equal(await page.getByLabel('看板泳道').inputValue(), 'none');
    await page.evaluate(key => localStorage.setItem(key, '{invalid'), key); await page.reload(); await waitDisplay(page); assert.equal(await page.getByLabel('看板泳道').inputValue(), 'none', '本機偏好損壞不覆蓋伺服器分組');
    await page.getByLabel('看板泳道').selectOption('assignee');
    await page.getByLabel('每組 WIP 上限（0 關閉）').fill('1'); await saveDisplay(page);
    const unassigned = page.getByRole('region', { name: '泳道 未指派', exact: true });
    await unassigned.waitFor();
    for (const width of [1440, 768, 390]) {
      await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 });
      await page.screenshot({ path: `${artifacts}/assignee-${width}.png`, fullPage: true });
    }
    const toggle = unassigned.getByRole('button', { name: '收合或展開 未指派', exact: true });
    await toggle.click(); assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
    await toggle.click(); assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.getByLabel('看板泳道').selectOption('none'); await saveDisplay(page);
    await page.getByLabel('看板卡片密度').selectOption('comfortable');
    const detailed = await first.boundingBox(); await first.locator('.issue-context').waitFor();
    await page.getByLabel('看板卡片密度').selectOption('compact');
    const compact = await first.boundingBox(); assert.ok(compact.height < detailed.height * .78, JSON.stringify({ compact, detailed }));
    assert.equal(await first.locator('.issue-context, .board-card-description, .due-date, .comment-count').count(), 0);
    assert.equal(await board.locator('.issue-card select, .card-state').count(), 0, '卡片不提供重複的狀態控制');
    await page.reload(); assert.equal(await page.getByLabel('看板卡片密度').inputValue(), 'compact');
    assert.equal(await board.getByText('快速編輯', { exact: true }).count(), 0);
    const editor = page.getByRole('dialog', { name: '任務詳細內容', exact: true });
    const detail = page.getByRole('region', { name: '任務完整頁', exact: true });
    await first.locator('.card-title').click();
    await page.waitForTimeout(500); // 超過原本單擊導頁的延遲
    assert.equal(await detail.count(), 0, '單擊標題不導頁');
    assert.equal(await editor.count(), 0, '單擊不開快速編輯');
    await first.locator('.identifier').click();
    assert.equal(await detail.count(), 0, '單擊卡片內容不導頁');
    await first.locator('.card-title').dblclick(); await detail.waitFor();
    assert.equal(await editor.count(), 0, '雙擊直接閱讀完整頁');
    await detail.getByRole('button', { name: '返回看板', exact: true }).click();
    await first.locator('.identifier').dblclick(); await detail.waitFor();
    await detail.getByRole('button', { name: '返回看板', exact: true }).click();
    await first.locator('.card-edit').press('Enter'); await editor.waitFor();
    await editor.getByRole('button', { name: '關閉任務', exact: true }).click();
    await first.locator('.card-edit').dblclick(); await editor.waitFor();
    assert.equal(await detail.count(), 0, '雙擊編輯按鈕不冒泡導頁');
    await editor.getByRole('button', { name: '關閉任務', exact: true }).click();
    await first.locator('.card-title').press('Enter'); await detail.waitFor();
    await detail.getByRole('button', { name: '返回看板', exact: true }).click();
    await page.getByLabel('看板卡片密度').selectOption('comfortable');
    for (const density of ['comfortable', 'compact']) { await page.getByLabel('看板卡片密度').selectOption(density); await first.screenshot({ path: `${artifacts}/card-${density}.png` }); }
    await page.setViewportSize({ width: 390, height: 844 });
    await first.locator('.card-title').tap(); await page.waitForTimeout(500); assert.equal(await detail.count(), 0, '手機單擊不導頁');
    await first.getByRole('button', { name: `編輯 ${tasks[0].identifier}`, exact: true }).tap(); await editor.waitFor(); await editor.getByRole('button', { name: '關閉任務', exact: true }).click();
    await changeBoardCardStateInDetail(page, tasks[0].identifier, 'inprogress');
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.getByLabel('看板卡片密度').selectOption('comfortable');
    await first.locator('.context-epic').click(); await detail.waitFor();
    assert.equal(await editor.count(), 0, '卡片內的 Epic 閱讀連結不開快速編輯');
    await detail.getByRole('button', { name: '返回看板', exact: true }).click();
    await page.getByLabel('看板泳道').selectOption('epic');
    await moveBoardCard(page, epic.identifier, 'inprogress');
    await board.locator(`[data-column="inprogress"] [data-issue="${epic.identifier}"]`).waitFor();
    const saved = (await call(page, 'getWorkspace')).issues.find(issue => issue.id === epic.id); assert.equal(saved.epicId, ''); assert.equal(saved.state, 'inprogress');
    const custom = await call(page, 'createBoard', { projectId: project.id, name: '單卡收錄', selectedIssueIds: [tasks[0].id], requestId: crypto.randomUUID() });
    await page.goto(`${boardUrl}/${custom.id}`); await page.locator('.issue-card').waitFor();
    assert.equal(await page.locator('.issue-card').count(), 1); assert.equal(await page.locator(`[data-issue="${epic.identifier}"]`).count(), 0, '單卡收錄不引入未收錄Epic');
    const dragBoard = await call(page, 'createBoard', { projectId: project.id, name: '短泳道拖曳', selectedIssueIds: [otherEpic.id, tasks[0].id], requestId: crypto.randomUUID() });
    await page.goto(`${boardUrl}/${dragBoard.id}`); await page.getByLabel('看板泳道').selectOption('epic');
    const destination = page.getByRole('region', { name: '泳道 會員功能第一版', exact: true }).locator('[data-column="inprogress"]');
    await page.locator(`[data-issue="${otherEpic.identifier}"]`).dragTo(destination, { sourcePosition: { x: 10, y: 10 }, targetPosition: { x: 5, y: 5 } });
    await page.locator(`[data-column="inprogress"] [data-issue="${otherEpic.identifier}"]`).waitFor();
    await page.locator('.issue-card.moving').waitFor({ state: 'detached' }); // 卡片先移到目標欄，等送出完成
    const moved = (await call(page, 'getWorkspace')).issues.find(issue => issue.id === otherEpic.id); assert.equal(moved.epicId, ''); assert.equal(moved.state, 'inprogress');
    await page.goto(boardUrl); await page.getByLabel('看板泳道').waitFor(); assert.equal(await page.getByLabel('看板泳道').inputValue(), 'epic', '看板偏好獨立保存');
    await page.addInitScript(() => { Storage.prototype.getItem = () => { throw new Error('storage disabled'); }; Storage.prototype.setItem = () => { throw new Error('storage disabled'); }; });
    await page.reload(); assert.equal(await page.getByLabel('看板泳道').inputValue(), 'type'); await page.getByLabel('看板泳道').selectOption('epic');
    const email = `board-reader-${crypto.randomUUID()}@example.test`;
    const invite = await call(page, 'inviteMember', { email, requestId: crypto.randomUUID() });
    const reader = await browser.newPage({ locale: 'zh-TW', viewport: { width: 1440, height: 1000 } });
    reader.on('pageerror', error => errors.push(error.message));
    await reader.goto(`${base}/login`);
    const person = await call(reader, 'register', { name: '看板讀者', email, password: 'isolated-board-reader-password', inviteToken: invite.token }, 'auth');
    await call(reader, 'acceptWorkspaceInvite', { inviteToken: invite.token }, 'auth');
    const acl = await call(page, 'getProjectMembers', { projectId: project.id });
    await call(page, 'setProjectMember', { projectId: project.id, userId: person.user.id, roleId: 'reader', expectedRevision: acl.revision, requestId: crypto.randomUUID() });
    await reader.goto(boardUrl); const readCard = reader.locator(`[data-issue="${tasks[0].identifier}"]`); await readCard.waitFor();
    assert.equal(await readCard.getAttribute('draggable'), 'false', '唯讀卡片不可拖曳');
    assert.equal(await readCard.locator('.card-edit').count(), 0, '唯讀卡片沒有快速編輯按鈕');
    await readCard.locator('.card-title').click(); await reader.waitForTimeout(500);
    assert.equal(await reader.getByRole('region', { name: '任務完整頁', exact: true }).count(), 0, '唯讀單擊也不導頁');
    await readCard.locator('.identifier').dblclick();
    await reader.getByRole('region', { name: '任務完整頁', exact: true }).waitFor();
    assert.equal(await reader.getByRole('dialog').count(), 0, '唯讀雙擊仍可閱讀完整頁');
    await reader.close();
    assert.deepEqual(errors, []);
  }
  writeFileSync(`${artifacts}/measurements.json`, JSON.stringify({ measurements, errors }, null, 2));
  console.log(`PASS: ${before ? '看板before畫面' : '單一垂直捲動／底卡、Epic收錄／狀態、偏好儲存／拒絕回退、密度、單擊無動作／雙擊完整頁／按鈕編輯／鍵盤／手機編輯'}，三尺寸`);
} finally { await browser?.close(); if (built) await new Promise(resolve => server?.httpServer.close(resolve)); else await server?.close(); }
