// JavaScript detection mode: the home page stays a cacheable 200 and the browser moves.
import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const env = readFileSync( new URL( '../../.env.test', import.meta.url ), 'utf8' ).match( /MG_MULTILANG_TEST_ENV=(.*)/ )[ 1 ].trim();

function setDetect( mode ) {
	execFileSync( 'wp', [ `--path=${ env }/site`, '--url=http://127.0.0.1:8899', 'eval', `mg_multilang()->settings()->update( array( 'detect' => '${ mode }' ) );` ], { stdio: 'ignore' } );
}

test.describe.serial( 'js mode', () => {
	test.beforeAll( () => setDetect( 'js' ) );
	test.afterAll( () => setDetect( 'server' ) );

	test.use( { locale: 'de-DE' } );

	test( 'raw response is 200 without Set-Cookie, the browser lands on /de/', async ( { page, playwright } ) => {
		const context = await playwright.request.newContext();
		const raw = await context.get( 'http://127.0.0.1:8899/', { headers: { 'Accept-Language': 'de' }, maxRedirects: 0 } );
		expect( raw.status() ).toBe( 200 );
		expect( raw.headers()[ 'set-cookie' ] ).toBeUndefined();

		await page.goto( '/' );
		await expect( page ).toHaveURL( 'http://127.0.0.1:8899/de/' );
		await page.goto( '/kontakt/' );
		await expect( page ).toHaveURL( 'http://127.0.0.1:8899/kontakt/' );
	} );
} );
