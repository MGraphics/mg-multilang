// End-to-end tests against a real WordPress served by PHP's built-in server
// on SQLite (no Docker). Start: npm run e2e. Proof output goes to E2E_OUTPUT_DIR.
import { defineConfig } from '@playwright/test';

const port = Number( process.env.E2E_PORT || 8899 );
const output = process.env.E2E_OUTPUT_DIR || 'test-results';

export default defineConfig( {
	testDir: 'tests/e2e',
	outputDir: `${ output }/artifacts`,
	fullyParallel: false,
	workers: 1,
	retries: 0,
	reporter: [ [ 'list' ], [ 'json', { outputFile: `${ output }/results.json` } ] ],
	use: {
		baseURL: `http://127.0.0.1:${ port }`,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	webServer: {
		command: `bash bin/serve-e2e.sh ${ port }`,
		url: `http://127.0.0.1:${ port }/wp-login.php`,
		reuseExistingServer: false,
		timeout: 120000,
		stdout: 'ignore',
		stderr: 'pipe',
	},
} );
