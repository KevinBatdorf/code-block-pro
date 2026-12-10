import { test as base, expect } from '@wordpress/e2e-test-utils-playwright';

const PLUGIN_PATH = '/plugins/code-block-pro/';

export const test = base.extend<{ pluginErrors: void }>({
	pluginErrors: [
		async ({ page }, use) => {
			const errors: string[] = [];
			page.on('pageerror', (error) => {
				if (error.stack?.includes(PLUGIN_PATH)) errors.push(error.stack);
			});
			// The plugin logs errors it already handled; React logs the render crashes.
			page.on('console', (message) => {
				if (message.type() !== 'error') return;
				if (message.location().url.includes(PLUGIN_PATH)) return;
				if (message.text().includes(PLUGIN_PATH)) errors.push(message.text());
			});
			await use();
			expect(errors, 'Errors thrown from the plugin').toEqual([]);
		},
		{ auto: true },
	],
});

export { expect };
