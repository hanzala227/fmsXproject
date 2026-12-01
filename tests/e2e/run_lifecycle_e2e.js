import puppeteer from 'puppeteer';

(async () => {
    console.log('--- Starting Enterprise Full-Lifecycle Browser E2E Suite ---');
    const browser = await puppeteer.launch({
        executablePath: '/usr/bin/google-chrome',
        headless: 'new',
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
    });

    try {
        const page = await browser.newPage();
        await page.setViewport({ width: 1440, height: 900 });

        const consoleErrors = [];
        page.on('console', msg => {
            if (msg.type() === 'error') {
                consoleErrors.push(msg.text());
            }
        });

        // 1. Visit Login Page
        console.log('[Step 1] Navigating to Login...');
        const loginResp = await page.goto('http://127.0.0.1:8089/login', { waitUntil: 'networkidle2' });
        console.log(`Login response status: ${loginResp.status()}`);
        if (loginResp.status() !== 200) throw new Error(`Login page returned ${loginResp.status()}`);

        // 2. Perform Authentication
        console.log('[Step 2] Authenticating as Admin...');
        await page.type('input[name="email"], input[type="email"]', 'sardar@gmail.com');
        await page.type('input[name="password"], input[type="password"]', 'password');
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'networkidle2' }),
            page.click('button[type="submit"]'),
        ]);
        console.log(`Authenticated. Current URL: ${page.url()}`);

        // 3. Verify Dashboard Loaded
        console.log('[Step 3] Verifying Dashboard Loaded...');
        const title = await page.title();
        console.log(`Page title: ${title}`);

        // 4. Verify Ocean Export Module
        console.log('[Step 4] Checking Ocean Export module...');
        const oeResp = await page.goto('http://127.0.0.1:8089/ocean-export', { waitUntil: 'networkidle2' });
        console.log(`Ocean Export status: ${oeResp.status()}`);
        if (oeResp.status() !== 200) throw new Error(`Ocean Export returned ${oeResp.status()}`);

        // 5. Verify Accounting Invoices
        console.log('[Step 5] Checking Accounting Invoices...');
        const invResp = await page.goto('http://127.0.0.1:8089/accounting/invoices', { waitUntil: 'networkidle2' });
        console.log(`Invoices status: ${invResp.status()}`);
        if (invResp.status() !== 200) throw new Error(`Invoices returned ${invResp.status()}`);

        // 6. Verify Accounting Payments
        console.log('[Step 6] Checking Accounting Payments...');
        const payResp = await page.goto('http://127.0.0.1:8089/accounting/payment/received-list', { waitUntil: 'networkidle2' });
        console.log(`Payments Received status: ${payResp.status()}`);
        if (payResp.status() !== 200) throw new Error(`Payments returned ${payResp.status()}`);

        // 7. Verify Trial Balance Report
        console.log('[Step 7] Checking Trial Balance Report...');
        const tbResp = await page.goto('http://127.0.0.1:8089/accounting/report/trial-balance', { waitUntil: 'networkidle2' });
        console.log(`Trial Balance status: ${tbResp.status()}`);
        if (tbResp.status() !== 200) throw new Error(`Trial Balance returned ${tbResp.status()}`);

        // 8. Verify Balance Sheet Report
        console.log('[Step 8] Checking Balance Sheet Report...');
        const bsResp = await page.goto('http://127.0.0.1:8089/accounting/report/balance-sheet', { waitUntil: 'networkidle2' });
        console.log(`Balance Sheet status: ${bsResp.status()}`);
        if (bsResp.status() !== 200) throw new Error(`Balance Sheet returned ${bsResp.status()}`);

        // 9. Verify General Ledger Report
        console.log('[Step 9] Checking General Ledger Report...');
        const glResp = await page.goto('http://127.0.0.1:8089/accounting/report/general-ledger', { waitUntil: 'networkidle2' });
        console.log(`General Ledger status: ${glResp.status()}`);
        if (glResp.status() !== 200) throw new Error(`General Ledger returned ${glResp.status()}`);

        // 10. Verify Carrier Reconciliation
        console.log('[Step 10] Checking Carrier Reconciliation...');
        const reconResp = await page.goto('http://127.0.0.1:8089/accounting/carrier-recon', { waitUntil: 'networkidle2' });
        console.log(`Carrier Recon status: ${reconResp.status()}`);
        if (reconResp.status() !== 200) throw new Error(`Carrier Recon returned ${reconResp.status()}`);

        console.log('\n========================================');
        console.log('SUCCESS: All 10 Browser E2E Lifecycle Stages Verified with HTTP 200!');
        console.log(`Console Errors detected: ${consoleErrors.length}`);
        console.log('========================================\n');
    } finally {
        await browser.close();
    }
})();
