import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, join, basename } from 'node:path';
import { readdirSync, readFileSync, mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';

// 設計稿截圖：掃描本目錄的 *.html, 依各檔 <script type="application/json" id="screens"> 宣告的畫面截圖。
// 每個畫面：{ "id": "board-empty", "hash": "board/empty", "query": "nav=mini", "widths": [1440] }
//   id 決定檔名 shots/<檔名>-<id>-<寬度>.png；hash 是 # 後面的「畫面/狀態」；query、widths 可省略, widths 預設 1440／768／390。
// 用法：node capture.mjs                全部 HTML
//       node capture.mjs project        只截 project.html
//       node capture.mjs project board,board-empty   只截指定畫面
// 每張都檢查不橫向溢出、沒有 JS 錯誤, 並擋掉所有外部網路請求。
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || '../../../frontend/node_modules/playwright/index.mjs');
const root = dirname(fileURLToPath(import.meta.url));
const [fileArg, idArg] = process.argv.slice(2);
const files = readdirSync(root)
  .filter(f => f.endsWith('.html'))
  .filter(f => !fileArg || f === fileArg || f === `${fileArg}.html`)
  .sort();
assert.ok(files.length, `找不到 ${fileArg || '*'}.html`);

function screensOf(file) {
  const m = readFileSync(join(root, file), 'utf8').match(/<script type="application\/json" id="screens">([\s\S]*?)<\/script>/);
  assert.ok(m, `${file} 沒有宣告 <script type="application/json" id="screens">`);
  const list = JSON.parse(m[1]);
  const ids = new Set();
  for (const s of list) {
    assert.ok(s.id && s.hash !== undefined, `${file} 的畫面缺 id 或 hash：${JSON.stringify(s)}`);
    assert.ok(!ids.has(s.id), `${file} 的畫面 id 重複：${s.id}`);
    ids.add(s.id);
  }
  return idArg ? list.filter(s => idArg.split(',').includes(s.id)) : list;
}

mkdirSync(join(root, 'shots'), { recursive: true });
const browser = await chromium.launch({ headless: true });
let count = 0;
try {
  for (const file of files) {
    const name = basename(file, '.html');
    const screens = screensOf(file);
    const url = pathToFileURL(join(root, file)).href;
    for (const width of [1440, 768, 390]) {
      const todo = screens.filter(s => (s.widths || [1440, 768, 390]).includes(width));
      if (!todo.length) continue;
      const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : 960 }, deviceScaleFactor: 2 });
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.route(/^https?:/, route => route.abort());
      for (const s of todo) {
        await page.goto(url + (s.query ? '?' + s.query : '') + '#' + s.hash);
        if (s.wait) await page.waitForTimeout(s.wait);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true, `${file} ${s.id}/${width} 橫向溢出`);
        await page.screenshot({ path: join(root, 'shots', `${name}-${s.id}-${width}.png`), fullPage: true });
        count++;
      }
      // 收合按鈕在展開與收合時位置相同
      if (width === 1440 && !idArg && await page.locator('#navToggle').count()) {
        await page.goto(url + '#' + todo[0].hash);
        const open = await page.locator('#navToggle').boundingBox();
        await page.click('#navToggle');
        await page.waitForTimeout(250);
        const closed = await page.locator('#navToggle').boundingBox();
        assert.deepEqual([open.x, open.y], [closed.x, closed.y], `${file} 收合按鈕位置改變`);
      }
      assert.deepEqual(errors, [], `${file}/${width} 有 JS 錯誤`);
      await page.close();
    }
  }
  console.log(`PASS ${count} 張`);
} finally { await browser.close(); }
