'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const {chromium} = require('playwright');

const base = 'http://127.0.0.1:8769';
const output = process.argv[2];
const widths = [390, 768, 1280, 1440];
const screens = {
    customer: [
        ['/templates/dashboard.php', 'customer-overview'],
        ['/templates/my_vms.php', 'customer-guests'],
        ['/templates/order_vm.php', 'customer-order'],
        ['/templates/billing.php?history_tab=debits', 'customer-billing'],
        ['/templates/network_topology.php', 'customer-topology'],
    ],
    admin: [
        ['/admin/', 'admin-overview'],
        ['/admin/proxmox.php', 'admin-guests'],
        ['/admin/nodes.php', 'admin-nodes'],
        ['/admin/users.php', 'admin-users'],
        ['/admin/settings.php', 'admin-settings'],
    ],
};

async function openPage(page, route) {
    const response = await page.goto(base + route, {waitUntil: 'domcontentloaded'});
    assert.equal(response?.status(), 200, route);
    assert.ok(!page.url().includes('/login/'), 'Unexpected login redirect: ' + route);
}

async function variant(page, expected) {
    assert.equal(await page.locator('html').getAttribute('data-panel-interface'), expected === 'new' ? 'new' : null);
}

async function profile(page) {
    const menu = page.locator('[data-interface-cookie]');
    if (await menu.isVisible()) return menu;
    const toggle = page.locator('.portal-account details summary, .aw-account summary, #userMenuBtn, #profileBtn, .user-menu-btn, .user-dropdown-btn').first();
    await toggle.click();
    await menu.waitFor({state: 'visible'});
    return menu;
}

async function choose(page, label) {
    const priorUrl = page.url();
    const menu = await profile(page);
    await Promise.all([
        page.waitForNavigation({waitUntil: 'domcontentloaded'}),
        menu.getByRole('button', {name: label, exact: true}).click(),
    ]);
    await page.waitForFunction(url => location.href === url, priorUrl);
    assert.equal(page.url(), priorUrl);
}

async function controls(page, selector = 'main, .main-content, .aw-main, .dashboard-wrapper') {
    return page.locator(selector).first().evaluate(root => ({
        actions: [...root.querySelectorAll('button,a,form')].map(node => [
            node.tagName,
            node.getAttribute('href') || node.getAttribute('action') || node.getAttribute('name') || node.id,
            node.getAttribute('method') || node.getAttribute('type') || '',
        ]),
        fields: [...root.querySelectorAll('input,select,textarea')].map(node => node.name).filter(Boolean),
    }));
}

async function reportLayout(page) {
    return page.evaluate(() => {
        const active = [...document.querySelectorAll('[data-interface-table]')].filter(element => element.getClientRects().length);
        const oversize = [...document.body.querySelectorAll('*')]
            .filter(element => element.getBoundingClientRect().right > innerWidth + 8 && element.getClientRects().length)
            .filter(element => !element.closest('[data-interface-table], .customer-map-viewport, [aria-hidden=true]')).slice(0, 12)
            .map(element => element.tagName + '.' + String(element.className).slice(0, 90));
        return {
            width: innerWidth,
            pageWidth: document.documentElement.scrollWidth,
            scrollRegions: active.length,
            offenders: oversize,
        };
    });
}

(async () => {
    const browser = await chromium.launch();
    const fixture = JSON.parse(await fs.readFile(path.join(output, 'sessions.json'), 'utf8'));
    const violations = [];
    const results = [];
    const app = await browser.newContext({viewport: {width: 1440, height: 1000}});
    const account = async name => {
        await app.addCookies([{name: fixture.cookie, value: fixture.sessions[name], url: base}]);
    };
    await app.route('**/*', route => {
        const request = new URL(route.request().url());
        if (request.origin === base) return route.continue();
        if (request.pathname.endsWith('/jquery-3.6.0.min.js')) {
            return route.fulfill({path: require.resolve('jquery/dist/jquery.min.js'), contentType: 'text/javascript'});
        }
        if (request.pathname.includes('/chart.js')) {
            const chart = path.join(path.dirname(require.resolve('chart.js')), 'chart.umd.js');
            return route.fulfill({path: chart, contentType: 'text/javascript'});
        }
        if (request.pathname.includes('/font-awesome/6.4.0/')) {
            const local = request.pathname.split('/font-awesome/6.4.0/').pop();
            const root = path.dirname(require.resolve('@fortawesome/fontawesome-free/package.json'));
            if (/^(css\/all\.min\.css|webfonts\/[\w.-]+\.woff2?)$/.test(local)) {
                return route.fulfill({path: path.join(root, local)});
            }
        }
        return route.abort();
    });
    const page = await app.newPage();
    try {
        await account('customer');
        const route = '/templates/billing.php?history_tab=debits&debits_per_page=10#history';
        await openPage(page, route);
        await variant(page, 'classic');
        const classic = await controls(page, '.billing-history');
        const classicTopup = await controls(page, '#payment-form');
        for (const field of ['amount', 'payment_method', 'topup_csrf', 'topup_request']) {
            assert.ok(classicTopup.fields.includes(field), 'Missing configured top-up field: ' + field);
        }
        await choose(page, 'Новый');
        await variant(page, 'new');
        await page.reload();
        await variant(page, 'new');
        const updated = await controls(page, '.billing-history');
        assert.deepEqual((await controls(page, '#payment-form')).fields, classicTopup.fields);
        assert.deepEqual(updated, classic, 'Debit filters, form fields and actions differ');
        await choose(page, 'Классический');
        await page.reload();
        await variant(page, 'classic');
        await choose(page, 'Новый');

        await account('admin');
        const otherRole = '/admin/user_edit.php?id=' + fixture.users.customer;
        await openPage(page, otherRole);
        await variant(page, 'classic');
        const adminClassic = await controls(page);
        await choose(page, 'Новый');
        await variant(page, 'new');
        await page.reload();
        await variant(page, 'new');
        assert.deepEqual(await controls(page), adminClassic, 'Account edit fields or actions differ');
        await choose(page, 'Классический');
        await page.reload();
        await variant(page, 'classic');
        await choose(page, 'Новый');
        await openPage(page, '/templates/settings.php#security');
        await variant(page, 'classic');
        await choose(page, 'Новый');
        await openPage(page, '/admin/proxmox.php');
        await variant(page, 'new');

        await account('fresh');
        await openPage(page, '/templates/my_vms.php');
        await variant(page, 'classic');
        for (const appearance of ['classic', 'new']) {
            const forbidden = await app.request.get(base + '/admin/users.php', {maxRedirects: 0});
            assert.ok([302, 303, 403].includes(forbidden.status()), 'Customer can open admin in ' + appearance);
            if (appearance === 'classic') await choose(page, 'Новый');
        }

        for (const role of ['customer', 'admin']) {
            await account(role);
            for (const [route, name] of screens[role]) {
                for (const width of widths) {
                    await page.setViewportSize({width, height: width < 768 ? 860 : 1000});
                    try {
                        await openPage(page, route);
                        await variant(page, 'new');
                        if (route.includes('network_topology.php')) {
                            await page.getByRole('button', {name: 'Схема', exact: true}).click();
                            await page.locator('#network-tree').waitFor({state: 'visible'});
                            await page.getByRole('button', {name: 'Граф', exact: true}).click();
                            await page.locator('#network-map').waitFor({state: 'visible'});
                        }
                        const layout = await reportLayout(page);
                        results.push({role, name, width, ...layout});
                        if (layout.pageWidth > width + 2) {
                            violations.push({route, width, ...layout});
                        }
                        if (width === 390 || width === 1440) {
                            await page.screenshot({path: path.join(output, name + '-' + width + '.png')});
                        }
                    } catch (error) {
                        violations.push({route, width, error: String(error)});
                    }
                }
            }
        }
        await fs.writeFile(path.join(output, 'checks.json'), JSON.stringify({results, violations}, null, 2));
        assert.deepEqual(violations, [], 'Layout or route errors, see checks.json');
    } catch (error) {
        await page.screenshot({path: path.join(output, 'failure.png')}).catch(() => {});
        throw error;
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
