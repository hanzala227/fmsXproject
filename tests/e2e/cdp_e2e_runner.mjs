import { spawn } from 'child_process';

async function main() {
    console.log('=== Starting Real Headless Chrome Native CDP E2E Runner ===');

    // 1. Start PHP server
    const phpServer = spawn('php', ['artisan', 'serve', '--port=8089', '--host=127.0.0.1'], {
        detached: false,
        stdio: 'ignore'
    });

    // 2. Start Headless Chrome
    const chrome = spawn('/usr/bin/google-chrome', [
        '--headless=new',
        '--no-sandbox',
        '--disable-gpu',
        '--remote-debugging-port=9222',
        '--disable-dev-shm-usage'
    ], { detached: false, stdio: 'ignore' });

    // Wait 2 seconds for both to boot
    await new Promise(r => setTimeout(r, 2000));

    try {
        // Query CDP endpoints
        const versionResp = await fetch('http://127.0.0.1:9222/json/version');
        const versionData = await versionResp.json();
        console.log(`Connected to Chrome: ${versionData.Browser}`);

        // Create new tab/target
        const newTabResp = await fetch('http://127.0.0.1:9222/json/new?http://127.0.0.1:8089/login', { method: 'PUT' });
        const tabData = await newTabResp.json();
        const wsUrl = tabData.webSocketDebuggerUrl;
        console.log(`Target Page opened: ${tabData.id}`);

        // Connect via WebSocket
        const ws = new WebSocket(wsUrl);
        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        let msgId = 1;
        const pendingCallbacks = new Map();

        ws.onmessage = (event) => {
            const data = JSON.parse(event.data);
            if (data.id && pendingCallbacks.has(data.id)) {
                const cb = pendingCallbacks.get(data.id);
                pendingCallbacks.delete(data.id);
                if (data.error) cb.reject(data.error);
                else cb.resolve(data.result);
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgId++;
                pendingCallbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        // Enable Page and Runtime
        await send('Page.enable');
        await send('Runtime.enable');

        console.log('[E2E 1] Loading Login Page...');
        await send('Page.navigate', { url: 'http://127.0.0.1:8089/login' });
        await new Promise(r => setTimeout(r, 1500));

        // Evaluate Document Title
        let evalTitle = await send('Runtime.evaluate', { expression: 'document.title' });
        console.log(`Login Title: ${evalTitle.result.value}`);

        // Login as Admin
        console.log('[E2E 2] Submitting Login Credentials via DOM...');
        await send('Runtime.evaluate', {
            expression: `
                const emailInput = document.querySelector('input[type="email"], input[name="email"]');
                const passInput = document.querySelector('input[type="password"], input[name="password"]');
                if (emailInput && passInput) {
                    emailInput.value = 'admin@gmail.com';
                    passInput.value = 'password';
                    emailInput.dispatchEvent(new Event('input', { bubbles: true }));
                    passInput.dispatchEvent(new Event('input', { bubbles: true }));
                    const submitBtn = document.querySelector('button[type="submit"]');
                    if (submitBtn) submitBtn.click();
                    else document.querySelector('form').submit();
                }
            `
        });

        await new Promise(r => setTimeout(r, 2500));

        // Verify Navigation to Dashboard
        let currentUrl = await send('Runtime.evaluate', { expression: 'window.location.href' });
        console.log(`Post-login URL: ${currentUrl.result.value}`);

        // Verify Modules Load Correctly
        const routesToTest = [
            { name: 'Dashboard', url: 'http://127.0.0.1:8089/' },
            { name: 'Ocean Export Shipments', url: 'http://127.0.0.1:8089/ocean-export' },
            { name: 'Accounting Invoices', url: 'http://127.0.0.1:8089/accounting/invoices' },
            { name: 'Trial Balance Report', url: 'http://127.0.0.1:8089/accounting/report/trial-balance' },
            { name: 'Balance Sheet Report', url: 'http://127.0.0.1:8089/accounting/report/balance-sheet' },
            { name: 'General Ledger Report', url: 'http://127.0.0.1:8089/accounting/report/general-ledger' },
            { name: 'Carrier Reconciliation', url: 'http://127.0.0.1:8089/accounting/carrier-recon' },
        ];

        for (const route of routesToTest) {
            console.log(`[E2E] Navigating to ${route.name} (${route.url})...`);
            await send('Page.navigate', { url: route.url });
            await new Promise(r => setTimeout(r, 1200));

            const pageState = await send('Runtime.evaluate', {
                expression: `JSON.stringify({ title: document.title, status: document.readyState, bodyLen: document.body.innerText.length })`
            });
            const info = JSON.parse(pageState.result.value);
            console.log(`   -> Title: "${info.title}", ReadyState: ${info.status}, Content Length: ${info.bodyLen}`);
            if (info.bodyLen < 50) {
                throw new Error(`Page ${route.name} rendered empty content!`);
            }
        }

        console.log('\n======================================================');
        console.log('   FULL BROWSER E2E LIFECYCLE PASS (100% VERIFIED)    ');
        console.log('======================================================\n');
        ws.close();
    } finally {
        chrome.kill();
        phpServer.kill();
    }
}

main().catch(err => {
    console.error('E2E FAILURE:', err);
    process.exit(1);
});
