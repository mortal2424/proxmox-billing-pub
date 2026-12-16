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

const otherScreens = {
    customer: [
        '/templates/my_networks.php', '/templates/projects.php', '/templates/monitoring.php',
        '/templates/billing.php?view=usage', '/templates/support.php', '/templates/settings.php#security',
        '/templates/telegram.php', '/templates/two_factor.php', '/docs/docs.php',
    ],
    admin: [
        '/admin/proxmox.php?view=nodes', '/admin/vms.php', '/admin/vm_add.php',
        '/admin/add_node.php', '/admin/add_cluster.php', '/admin/l3vpn.php', '/admin/image.php',
        '/admin/user_add.php', '/admin/quotas.php', '/admin/payments.php', '/admin/payment_add.php',
        '/admin/ticket.php', '/admin/docs_categories.php', '/admin/docs_editor.php?action=create',
        '/admin/captcha_settings.php', '/admin/google_settings.php', '/admin/legal_info.php',
        '/admin/console_settings.php', '/admin/license_status.php', '/admin/backup.php',
        '/admin/logs.php', '/admin/update.php',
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
        await app.addCookies([{name: 'homevlad_view_' + fixture.users.customer, value: 'classic', url: base}]);
        await page.reload();
        await variant(page, 'classic');
        assert.match(await page.locator('body').getAttribute('class'), /workspace-billing/);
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
        await choose(page, 'Текущий');
        await page.reload();
        await variant(page, 'classic');
        await choose(page, 'Новый');

        await account('admin');
        const otherRole = '/admin/user_edit.php?id=' + fixture.users.customer;
        await openPage(page, '/admin/?view=classic');
        await variant(page, 'classic');
        assert.equal(await page.locator('body.dashboard-workspace').count(), 1);
        await openPage(page, otherRole);
        await variant(page, 'classic');
        const adminClassic = await controls(page);
        await choose(page, 'Новый');
        await variant(page, 'new');
        await page.reload();
        await variant(page, 'new');
        assert.deepEqual(await controls(page), adminClassic, 'Account edit fields or actions differ');
        await choose(page, 'Текущий');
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
        const routeChecks = [];
        for (const role of ['customer', 'admin']) {
            await account(role);
            for (const route of otherScreens[role]) {
                try {
                    await page.setViewportSize({width: 1280, height: 900});
                    await openPage(page, route);
                    await variant(page, 'new');
                    const layout = await reportLayout(page);
                    assert.ok(layout.pageWidth <= 1282, JSON.stringify(layout));
                    const diagnostics = await page.locator('body').innerText();
                    assert.ok(!/Fatal error|Uncaught PDOException|Database connection error/.test(diagnostics), 'PHP error');
                    routeChecks.push({role, route, result: 'rendered'});
                } catch (error) {
                    routeChecks.push({role, route, result: String(error)});
                }
            }
        }

        async function sectionMenuCustomer() {
            await account('customer');
            await openPage(page, '/templates/my_vms.php');
            await page.getByRole('button', {name:'Все разделы', exact:true}).press('/');
            const customerSections = page.getByRole('dialog', {name:'Все разделы'});
            await customerSections.waitFor({state:'visible'});
            await customerSections.getByRole('link', {name:'Топология сети', exact:true}).waitFor({state:'visible'});
            await page.keyboard.press('Escape');
            await customerSections.waitFor({state:'hidden'});
        }

        await account('admin');
        await page.setViewportSize({width: 390, height: 860});
        await openPage(page, '/admin/proxmox.php');
        const guest = page.getByRole('button', {name:/^demo-compute-admin/}).first();
        await guest.press('Enter');
        await page.locator('#aw-detail').waitFor({state:'visible'});
        assert.equal(await page.evaluate(() => document.activeElement.id), 'aw-close');
        await page.keyboard.press('Escape');
        await page.locator('#aw-detail').waitFor({state:'hidden'});
        assert.ok(await guest.evaluate(node => document.activeElement === node), 'Focus did not return to the VM row');
        const sectionsButton = page.getByRole('button', {name:'Все разделы', exact:true});
        await sectionsButton.click();
        const adminSections = page.getByRole('dialog', {name:'Все разделы'});
        await adminSections.waitFor({state:'visible'});
        await adminSections.getByRole('link', {name:'Резервные копии',exact:true}).waitFor({state:'visible'});
        await page.keyboard.press('Escape');
        await adminSections.waitFor({state:'hidden'});
        assert.ok(await sectionsButton.evaluate(button => document.activeElement === button), 'Focus did not return to the section menu button');
        await sectionMenuCustomer();
        const palettes = [
            ['Cloud Mint', 'mint', '#f1f9f5', '#08734e'],
            ['Midnight', 'midnight', '#101c23', '#7ae5c0'],
            ['Cloud Blue', 'cloud', '#edf5ff', '#0067d7'],
        ];
        const paletteChecks = [];
        for (const role of ['admin', 'customer']) {
            await account(role);
            const route = role === 'admin' ? '/admin/proxmox.php' : '/templates/dashboard.php';
            const width = role === 'admin' ? 1440 : 390;
            await page.setViewportSize({width, height: 1000});
            await openPage(page, route);
            const html = page.locator('html');
            assert.equal(await html.getAttribute('data-panel-palette'), 'mint');
            const selectedUrl = page.url();
            for (const [label, name, canvas, accent] of palettes) {
                await profile(page);
                await page.getByRole('group', {name: 'Цветовая тема'}).getByRole('button', {name: label, exact: true}).press('Enter');
                assert.equal(page.url(), selectedUrl, 'Palette switching navigated away');
                assert.equal(await html.getAttribute('data-panel-palette'), name);
                assert.equal(await page.getByRole('button', {name: label, exact: true}).getAttribute('aria-pressed'), 'true');
                await page.reload();
                assert.equal(await html.getAttribute('data-panel-palette'), name, 'Palette did not persist');
                const expectedScheme = name === 'midnight' ? 'dark' : 'light';
                const colors = await html.evaluate(node => {
                    const css = getComputedStyle(node);
                    return [css.getPropertyValue('--ui-canvas').trim(), css.getPropertyValue('--ui-action').trim(), css.colorScheme];
                });
                assert.deepEqual(colors, [canvas, accent, expectedScheme]);
                assert.equal(await html.getAttribute('data-theme'), expectedScheme);
                assert.ok((await reportLayout(page)).pageWidth <= width + 2);
                await page.screenshot({path: path.join(output, role + '-' + name + '-' + width + '.png')});
                paletteChecks.push({role, name, width, colors});
            }
            await choose(page, 'Текущий');
            assert.equal(await html.getAttribute('data-panel-palette'), null);
            assert.equal(await page.getByRole('group', {name: 'Цветовая тема'}).count(), 0);
            await choose(page, 'Новый');
            assert.equal(await html.getAttribute('data-panel-palette'), 'cloud');
        }

        await fs.writeFile(path.join(output, 'checks.json'), JSON.stringify({results, violations, routeChecks, paletteChecks}, null, 2));
        assert.deepEqual(violations, [], 'Layout or route errors, see checks.json');
        assert.deepEqual(routeChecks.filter(check => check.result !== 'rendered'), [], 'Additional routes need review');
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
