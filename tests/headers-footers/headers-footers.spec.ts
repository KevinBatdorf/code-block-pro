import type { Page } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { expect, test } from '../fixtures';
import {
	addCode,
	getBlock,
	openPanel,
	setFooter,
	setHeader,
	setupCodeBlock,
} from '../helpers';

const savedFooterHref = (page: Page, footerLink: string) =>
	page.evaluate((footerLink) => {
		const { data, blocks } = (window as any).wp;
		const [block] = data.select('core/block-editor').getBlocks();
		const html = blocks.getSaveContent(block.name, {
			...block.attributes,
			footerLink,
		});
		const link = new DOMParser()
			.parseFromString(html, 'text/html')
			.querySelector('a.cbp-footer-link');
		return link ? link.getAttribute('href') : null;
	}, footerLink);

test.beforeEach(async ({ admin, editor, page, requestUtils }) => {
	await setupCodeBlock({ admin, editor, page, requestUtils });
});

test.describe('Headers', () => {
	test('Default header renders and can switch types', async ({
		page,
		editor,
	}) => {
		await addCode(editor, 'const x = 1;');
		const block = getBlock(editor);
		// Default is headlights - has colored circles
		const headerHtml = await block.innerHTML();
		expect(headerHtml).toContain('FF5F56'); // Red circle color
		// Switch to headlightsMuted
		await setHeader(page, 'headlightsMuted');
		const updatedHtml = await block.innerHTML();
		expect(updatedHtml).toContain('d8dee9'); // Muted color
	});

	test('Header accepts text input', async ({ page, editor }) => {
		await addCode(editor, 'const x = 1;');
		await setHeader(page, 'simpleString');
		const block = getBlock(editor);
		// Should show language name (JavaScript)
		await expect(block).toContainText('JavaScript');
		// Change language to Ruby
		await openPanel(page, 'Language');
		await page.locator('#code-block-pro-language').selectOption('ruby');
		await openPanel(page, 'Header Type');
		await expect(block).toContainText('Ruby');
		// Type custom header text
		await page.locator('#code-block-pro-header-text').fill('Hello WordPress');
		await expect(block).toContainText('Hello WordPress');
	});
});

test.describe('Footers', () => {
	test('No footer by default; can add and remove', async ({ page, editor }) => {
		await addCode(editor, 'const x = 1;');
		await setHeader(page, 'none');
		const block = getBlock(editor);
		// With no header and no footer, there should be no "JavaScript" text
		// (only the code itself should be visible)
		await expect(block).not.toContainText('JavaScript');
		// Add footer — should now show language name
		await setFooter(page, 'simpleStringEnd');
		await expect(block).toContainText('JavaScript');
		// Remove footer
		await setFooter(page, 'none');
		await expect(block).not.toContainText('JavaScript');
	});

	test('Footer accepts text input', async ({ page, editor }) => {
		await addCode(editor, 'const x = 1;');
		await setHeader(page, 'none');
		await setFooter(page, 'simpleStringEnd');
		const block = getBlock(editor);
		// Should show "JavaScript" as default
		await expect(block).toContainText('JavaScript');
		// Switch language
		await openPanel(page, 'Language');
		await page.locator('#code-block-pro-language').selectOption('ruby');
		await openPanel(page, 'Footer Type');
		await expect(block).toContainText('Ruby');
		// Type custom footer text
		await page.locator('#code-block-pro-footer-text').fill('Custom Footer');
		await expect(block).toContainText('Custom Footer');
	});
});

test.describe('Footer links', () => {
	test('Links with a scheme WordPress does not allow save as text', async ({
		page,
		editor,
	}) => {
		await addCode(editor, 'const x = 1;');
		await setFooter(page, 'simpleStringEnd');
		for (const link of [
			'javascript:void(0)',
			' JavaScript:void(0)',
			'java\tscript:void(0)',
			'&#106;avascript:void(0)',
			'javascript&colon;void(0)',
			'feed:javascript:void(0)',
			'vbscript:msgbox(1)',
			'data:text/html;base64,PGI+aGk8L2I+',
		]) {
			expect(await savedFooterHref(page, link), link).toBeNull();
		}
	});

	test('Other links save exactly as typed', async ({ page, editor }) => {
		await addCode(editor, 'const x = 1;');
		await setFooter(page, 'simpleStringEnd');
		for (const link of [
			'https://example.com/a?b=1&c=2',
			'HTTP://EXAMPLE.COM',
			'mailto:me@example.com',
			'/docs/page',
			'docs/page',
			'#top',
			'/wiki/Special:Search',
		]) {
			expect(await savedFooterHref(page, link)).toBe(link);
		}
	});

	test("An Author's javascript: link stays text after an admin recovers the block", async ({
		admin,
		editor,
		page,
		requestUtils,
	}, testInfo) => {
		await addCode(editor, 'const x = 1;');
		await setFooter(page, 'simpleStringEnd');
		const user = {
			username: `author${testInfo.retry}`,
			password: 'author-password',
		};
		// HTML that doesn't match the block, so the admin's editor offers recovery.
		const content = await page.evaluate(async (user) => {
			const { apiFetch, blocks, data } = (window as any).wp;
			await apiFetch({
				path: '/wp/v2/users',
				method: 'POST',
				data: {
					...user,
					email: `${user.username}@example.com`,
					roles: ['author'],
				},
			});
			const [block] = data.select('core/block-editor').getBlocks();
			const markup = blocks.serialize({
				...block,
				attributes: { ...block.attributes, footerLink: 'javascript:void(0)' },
			});
			return markup.replace(
				/-->[\s\S]*<!--/,
				'--><div class="wp-block-kevinbatdorf-code-block-pro"></div><!--',
			);
		}, user);
		await editor.saveDraft();

		const author = await RequestUtils.setup({
			user,
			baseURL: testInfo.project.use.baseURL,
		});
		const response = await author.request.post('?rest_route=/wp/v2/posts', {
			headers: { 'X-WP-Nonce': await author.login() },
			data: { title: 'Footer link', content, status: 'draft' },
			failOnStatusCode: true,
		});
		const { id, content: stored } = await response.json();
		await author.request.dispose();
		expect(stored.raw).toContain('"footerLink":"javascript:void(0)"');
		// Playground keeps one login for every client, so sign the admin back in.
		await requestUtils.login();

		await admin.visitAdminPage('post.php', `post=${id}&action=edit`);
		await editor.canvas
			.locator('.block-editor-warning__action button')
			.first()
			.click();
		await editor.saveDraft();
		const saved = await page.evaluate(
			(id) =>
				(window as any).wp.apiFetch({
					path: `/wp/v2/posts/${id}?context=edit`,
				}),
			id,
		);
		expect(saved.content.raw).not.toContain('href="javascript:');
		await expect(getBlock(editor).locator('a.cbp-footer-link')).toHaveCount(0);

		await page.goto(`/?p=${id}&preview=true`);
		const block = page.locator('.wp-block-kevinbatdorf-code-block-pro');
		await expect(block).toContainText('JavaScript');
		await expect(block.locator('a.cbp-footer-link')).toHaveCount(0);
	});
});
