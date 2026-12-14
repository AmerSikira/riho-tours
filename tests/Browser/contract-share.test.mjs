import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { after, before, test } from 'node:test';
import puppeteer from 'puppeteer';
import ts from 'typescript';

let browser;
let server;
let origin;

before(async () => {
    const source = await readFile(
        new URL('../../resources/js/lib/share-window.ts', import.meta.url),
        'utf8',
    );
    const script = ts
        .transpileModule(source, {
            compilerOptions: {
                target: ts.ScriptTarget.ES2022,
                module: ts.ModuleKind.ES2022,
            },
        })
        .outputText.replace('export async function', 'async function');
    server = createServer((request, response) => {
        response.setHeader('Content-Type', 'text/html');

        if (request.url.startsWith('/shared')) {
            response.end('<p>Contract link opened</p>');

            return;
        }

        response.end(`<button id="share">Share</button><script>${script}
            window.prepared = 0;
            document.querySelector('#share').onclick = async () => {
                try {
                    await openPreparedShareWindow(async () => {
                        window.prepared++;
                        await new Promise(resolve => setTimeout(resolve, window.preparationDelay));
                        return '/shared?signature=complete-test-signature';
                    });
                } catch (error) { window.shareError = error.message; }
            };
        </script>`);
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    // Puppeteer normally disables popup blocking; keep the browser's real policy enabled.
    browser = await puppeteer.launch({
        headless: true,
        ignoreDefaultArgs: ['--disable-popup-blocking'],
        args: ['--no-sandbox'],
    });
});

after(async () => {
    await browser?.close();

    if (server) {
        await new Promise((resolve) => server.close(resolve));
    }
});

for (const scenario of [
    { name: 'immediate desktop', delay: 0, mobile: false },
    { name: 'slow desktop', delay: 6500, mobile: false },
    { name: 'slow mobile viewport', delay: 6500, mobile: true },
]) {
    test(`real Chromium opens the complete link after ${scenario.name} preparation`, async () => {
        const context = await browser.createBrowserContext();

        try {
            const page = await context.newPage();
            await page.setViewport({
                width: scenario.mobile ? 390 : 1280,
                height: 844,
                isMobile: scenario.mobile,
                hasTouch: scenario.mobile,
            });
            await page.goto(origin);
            await page.evaluate((delay) => {
                window.preparationDelay = delay;
            }, scenario.delay);
            const opened = browser.waitForTarget(
                (target) => target.opener() === page.target(),
                { timeout: 15000 },
            );
            await page.click('#share');
            const popup = await (await opened).page();
            await popup.waitForFunction(() => location.pathname === '/shared', {
                timeout: 15000,
            });
            assert.equal(
                new URL(popup.url()).searchParams.get('signature'),
                'complete-test-signature',
            );
            assert.equal(await popup.evaluate(() => window.opener), null);
            assert.equal(await page.evaluate(() => window.prepared), 1);
        } finally {
            await context.close();
        }
    });
}

test('real browser reports blocked popups without preparing a share', async () => {
    const page = await browser.newPage();

    try {
        await page.goto(origin);
        await page.evaluate(() => {
            window.open = () => null;
        });
        await page.click('#share');
        await page.waitForFunction(() => window.shareError);
        assert.match(
            await page.evaluate(() => window.shareError),
            /Preglednik je blokirao/,
        );
        assert.equal(await page.evaluate(() => window.prepared), 0);
    } finally {
        await page.close();
    }
});
