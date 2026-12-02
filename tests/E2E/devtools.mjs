// Minimal Chrome DevTools Protocol driver for the end-to-end tests (Node >= 22, no dependency).
import { spawn } from 'node:child_process';
import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

export const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

export async function launchBrowser({ port = process.env.DEVTOOLS_PORT ?? '9444', width = 1280, height = 900, screenshots = 'var/e2e' } = {}) {
    mkdirSync(screenshots, { recursive: true });
    const profile = mkdtempSync(join(tmpdir(), 'akawaka-chromium-'));
    const chrome = spawn(process.env.CHROMIUM_BIN ?? 'chromium', [
        '--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${port}`,
        `--user-data-dir=${profile}`, `--window-size=${width},${height}`, 'about:blank',
    ], { stdio: 'ignore' });

    let target;
    for (let i = 0; i < 50 && !target; i++) {
        try { target = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).find((t) => t.type === 'page'); } catch { /* not ready */ }
        if (!target) await sleep(200);
    }
    if (!target) { chrome.kill('SIGKILL'); throw new Error('Chromium did not start'); }

    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve) => (ws.onopen = resolve));

    let id = 0;
    const pending = new Map();
    const errors = [];
    ws.onmessage = (message) => {
        const data = JSON.parse(message.data);
        if (data.id && pending.has(data.id)) {
            const call = pending.get(data.id);
            pending.delete(data.id);
            data.error ? call.reject(new Error(data.error.message)) : call.resolve(data.result);
        } else if (data.method === 'Runtime.exceptionThrown') {
            errors.push(JSON.stringify(data.params.exceptionDetails).slice(0, 200));
        }
    };

    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const callId = ++id;
        pending.set(callId, { resolve, reject });
        ws.send(JSON.stringify({ id: callId, method, params }));
    });
    const evaluate = async (expression) => {
        const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails).slice(0, 300));
        return result.result.value;
    };
    const waitFor = async (expression, timeout = 8000) => {
        const end = Date.now() + timeout;
        while (Date.now() < end) {
            try { if (await evaluate(expression)) return true; } catch { /* page navigating */ }
            await sleep(100);
        }
        return false;
    };

    await send('Page.enable');
    await send('Runtime.enable');
    await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });

    return {
        send, evaluate, waitFor, errors,
        async go(url) { await send('Page.navigate', { url }); await waitFor(`document.readyState === 'complete'`, 20000); await sleep(400); },
        async screenshot(name) { writeFileSync(join(screenshots, `${name}.png`), Buffer.from((await send('Page.captureScreenshot', { format: 'png' })).data, 'base64')); },
        async close() { try { ws.close(); } catch { /* already closed */ } chrome.kill('SIGKILL'); },
    };
}

export function reporter() {
    const lines = [];
    let failed = 0;
    return {
        check(name, ok, detail = '') { lines.push(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : `  -> ${detail}`}`); if (!ok) failed++; },
        finish() { console.log(lines.join('\n')); console.log(`\n${lines.length - failed}/${lines.length} passed`); return failed === 0; },
    };
}
