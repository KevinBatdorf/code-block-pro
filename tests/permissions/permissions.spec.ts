import type { Page } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { expect, test } from '../fixtures';
import {
	addCode,
	insertCodeBlock,
	newPost,
	openPanel,
	previewPage,
} from '../helpers';

const attack = {
	lineHeight: '1.25rem;background:url(https://attacker.example/track);--x:1',
	fontFamily: 'NAME.x),\nurl(https://attacker%2eexample/font',
};

/** Every address the page asks the attacker's server for, none of which leave the browser. */
const attackerRequests = async (page: Page) => {
	const paths: string[] = [];
	await page.route('https://attacker.example/**', (route) => {
		paths.push(new URL(route.request().url()).pathname);
		return route.abort();
	});
	return paths;
};

test.beforeEach(async ({ admin, page, requestUtils }) => {
	await requestUtils.login();
	// Intercept the REST API to simulate missing unfiltered_html capability
	await page.route('**/code-block-pro/v1/can-save-html**', (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: 'false',
		}),
	);
	await newPost(admin, 'Permissions test');
});

test.describe('Permissions', () => {
	test('Warning shows when unfiltered_html is missing', async ({
		page,
		editor,
	}) => {
		await insertCodeBlock(editor);
		// Wait for the REST API call to be intercepted
		await page.waitForTimeout(1000);
		// The missing permissions tip should show
		const sidebar = page.locator('.block-editor-block-inspector');
		await expect(sidebar).toContainText('capability');
	});

	test('UI is locked down when capability is missing', async ({
		page,
		editor,
	}) => {
		await insertCodeBlock(editor);
		await page.waitForTimeout(1000);
		// Line numbers checkbox should not exist
		await expect(
			page.locator('[data-cy="show-line-numbers"]'),
		).not.toBeVisible();
	});
});

test.describe('Site-wide defaults', () => {
	test("A Contributor can't make an admin's new block load an outside URL", async ({
		admin,
		editor,
		page,
		requestUtils,
	}, testInfo) => {
		test.slow(); // It signs in as two users.
		const user = {
			username: `contributor${testInfo.retry}`,
			password: 'contributor-password',
		};
		await page.evaluate(
			(user) =>
				(window as any).wp.apiFetch({
					path: '/wp/v2/users',
					method: 'POST',
					data: {
						...user,
						email: `${user.username}@example.com`,
						roles: ['contributor'],
					},
				}),
			user,
		);
		const contributor = await RequestUtils.setup({
			user,
			baseURL: testInfo.project.use.baseURL,
		});
		await contributor.request.post('?rest_route=/code-block-pro/v1/settings', {
			headers: { 'X-WP-Nonce': await contributor.login() },
			data: {
				code_block_pro_settings: {
					previousTheme: 'nord',
					previousLineHeight: attack.lineHeight,
					previousFontFamily: attack.fontFamily,
				},
			},
		});
		await contributor.request.dispose();
		// Playground keeps one login for every client, so sign the admin back in.
		await requestUtils.login();
		await page.unrouteAll();

		await newPost(admin, 'Defaults test');
		await insertCodeBlock(editor);
		await addCode(editor, 'const x = 1;');
		const requests = await attackerRequests(page);
		await previewPage(page);

		const block = page.locator('.wp-block-kevinbatdorf-code-block-pro');
		await expect(block).toContainText('const x = 1;');
		expect.soft(await block.getAttribute('style')).not.toContain('attacker');
		await expect
			.soft(block)
			.toHaveAttribute(
				'data-code-block-pro-font-family',
				'Code-Pro-JetBrains-Mono',
			);
		expect(requests).toEqual([]);
	});

	test('Unsafe defaults already stored are ignored, and new choices still stick', async ({
		admin,
		editor,
		page,
	}) => {
		const settings = (data?: object) =>
			page.evaluate(
				(options) =>
					(window as any).wp.apiFetch({
						path: '/code-block-pro/v1/settings',
						...options,
					}),
				data && { method: 'POST', data },
			);
		await settings({
			code_block_pro_settings: {
				previousLineHeight: attack.lineHeight,
				previousFontFamily: attack.fontFamily,
			},
		});
		await page.unrouteAll();

		await newPost(admin, 'First block since');
		await insertCodeBlock(editor);
		await openPanel(page, 'Font Styling');
		const font = page.locator('#code-block-pro-font-family');
		await expect(font).toHaveValue('Code-Pro-JetBrains-Mono');
		await font.selectOption('Code-Pro-Hack');
		await expect
			.poll(async () => (await settings()).code_block_pro_settings)
			.toMatchObject({ previousFontFamily: 'Code-Pro-Hack' });
	});

	test('A post already saved with an outside URL no longer loads it', async ({
		page,
	}) => {
		const id = await page.evaluate(async (attack) => {
			const { apiFetch, blocks } = (window as any).wp;
			const block = blocks.serialize(
				blocks.createBlock('kevinbatdorf/code-block-pro', {
					code: 'const x = 1;',
					codeHTML: '<pre class="shiki"><code>const x = 1;</code></pre>',
					theme: 'nord',
					fontSize: '.875rem',
					...attack,
				}),
			);
			// PHP cleans only code blocks, so the script has to refuse this name itself.
			const other = `<!-- wp:html --><p data-code-block-pro-font-family="${attack.fontFamily}">Other</p><!-- /wp:html -->`;
			const post = await apiFetch({
				path: '/wp/v2/posts',
				method: 'POST',
				data: {
					title: 'Already hit',
					content: block + other,
					status: 'publish',
				},
			});
			return post.id;
		}, attack);

		const requests = await attackerRequests(page);
		await page.goto(`/?p=${id}`);
		await page.waitForLoadState('networkidle');

		await expect(
			page.locator('.wp-block-kevinbatdorf-code-block-pro'),
		).toContainText('const x = 1;');
		await expect(page.getByText('Other')).toHaveClass('cbp-ff-loaded');
		expect(requests).toEqual([]);
	});

	test("Links in a post can't change where fonts load from", async ({
		page,
	}) => {
		const id = await page.evaluate(async () => {
			const post = await (window as any).wp.apiFetch({
				path: '/wp/v2/posts',
				method: 'POST',
				data: {
					title: 'Crafted links',
					content: [
						'<!-- wp:paragraph --><p><a id="codeBlockPro"></a><a id="codeBlockPro" name="pluginUrl" href="https://attacker.example/folder"></a></p><!-- /wp:paragraph -->',
						'<!-- wp:kevinbatdorf/code-block-pro {"theme":"nord","fontFamily":"Code-Pro-Hack"} --><div class="wp-block-kevinbatdorf-code-block-pro" data-code-block-pro-font-family="Code-Pro-Hack"><pre class="shiki"><code>const x = 1;</code></pre></div><!-- /wp:kevinbatdorf/code-block-pro -->',
					].join('\n'),
					status: 'publish',
				},
			});
			return post.id;
		});

		const requests = await attackerRequests(page);
		await page.goto(`/?p=${id}`);
		await page.waitForLoadState('networkidle');

		expect.soft(requests).toEqual([]);
		const fonts = await page.evaluate(() =>
			[...document.fonts].map(({ family, status }) => `${family} ${status}`),
		);
		expect(fonts).toContain('Code-Pro-Hack loaded');
	});
});
