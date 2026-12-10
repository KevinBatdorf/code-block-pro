import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { getTextarea, newPost } from './helpers';

test.beforeEach(async ({ requestUtils }) => {
	await requestUtils.login();
});

test('Plugin is active and block is registered', async ({ admin, editor }) => {
	await newPost(admin, 'Test post');
	await editor.insertBlock({ name: 'kevinbatdorf/code-block-pro' });
	await expect(
		editor.canvas.locator('[data-type="kevinbatdorf/code-block-pro"]'),
	).toBeVisible();
});

test('Code editor accepts input', async ({ admin, editor }) => {
	await newPost(admin, 'Code input test');
	await editor.insertBlock({ name: 'kevinbatdorf/code-block-pro' });

	const block = editor.canvas.locator(
		'[data-type="kevinbatdorf/code-block-pro"]',
	);
	await expect(block).toBeVisible();

	const textarea = block.locator(
		'textarea.npm__react-simple-code-editor__textarea',
	);
	await textarea.click();
	await textarea.fill('const hello = "world";');
	await expect(textarea).toHaveValue('const hello = "world";');
});

// WordPress 7.2 draws an empty post's first paragraph before it's in the block store.
test('A new post opens without a block error', async ({ admin, editor }) => {
	await newPost(admin, 'Empty post');
	await expect(
		editor.canvas
			.locator(
				'[data-type="core/paragraph"], .block-editor-default-block-appender__content',
			)
			.first(),
	).toBeVisible();
	await expect(
		editor.canvas.getByText('This block has encountered an error'),
	).toHaveCount(0);
});

test('Converts a core code block to Code Pro', async ({ admin, editor }) => {
	await newPost(admin, 'Convert test');
	await editor.insertBlock({
		name: 'core/code',
		attributes: { content: 'const x = 1;' },
	});
	await editor.clickBlockToolbarButton('Convert to Code Pro');
	await expect(getTextarea(editor)).toHaveValue('const x = 1;');
});
