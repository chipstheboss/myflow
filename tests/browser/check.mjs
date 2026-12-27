// What every page must respect: nothing too wide, too small, out of its card or hard to read. Takes a screenshot too.
import { mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

export const results = new URL('./results/', import.meta.url);
mkdirSync(results, { recursive: true });
const axe = fileURLToPath(import.meta.resolve('axe-core/axe.min.js'));

export async function check(page, name, width, prefix = 'design') {
    // Buttons are faded while the server answers, which starts an instant after the press: wait for a quiet moment.
    await page.evaluate(() => { window.quietSince = null; });
    await page.waitForFunction(() => {
        window.quietSince = document.querySelector('[data-loading]') ? null : (window.quietSince ?? performance.now());
        return window.quietSince !== null && performance.now() - window.quietSince > 200;
    });
    const { overflow, small } = await page.evaluate(() => ({
        overflow: document.documentElement.scrollWidth - innerWidth,
        small: [...document.querySelectorAll('button, a, select, textarea, input:not([type=radio], [type=checkbox], [type=hidden])')]
            .filter((e) => e.checkVisibility() && !e.matches('[href="#content"]'))
            .filter((e) => e.getBoundingClientRect().height < 44 || e.getBoundingClientRect().width < 44).map((e) => e.outerHTML.slice(0, 120)),
    }));
    assert.ok(overflow <= 0, `${name} ${width}: wider than the screen`);
    assert.deepEqual(small, [], `${name} ${width}: too small to press`);
    await page.addScriptTag({ path: axe });
    const { violations } = await page.evaluate(() => window.axe.run());
    assert.deepEqual(violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).join(' | ')}`), [], `${name} ${width}: accessibility`);
    // Nothing may stick out of its card
    const out = await page.evaluate(() => [...document.querySelectorAll('section.bg-card *')].filter((e) => e.checkVisibility() && !e.closest('.sr-only, svg'))
        .filter((e) => e.getBoundingClientRect().right > e.closest('section.bg-card').getBoundingClientRect().right - 8 && e.getBoundingClientRect().width > 0).map((e) => e.outerHTML.slice(0, 100)));
    assert.deepEqual(out, [], `${name} ${width}: outside its card`);
    // A window as tall as the page, so that the fixed menu is drawn in its real place
    const window = page.viewportSize();
    await page.setViewportSize({ width, height: Math.max(window.height, await page.evaluate(() => document.documentElement.scrollHeight)) });
    await page.screenshot({ path: fileURLToPath(new URL(`${prefix}-${name}-${width}.png`, results)) });
    await page.setViewportSize(window);
    console.log(`ok ${name} ${width}`);
}
