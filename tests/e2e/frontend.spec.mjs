// Switcher, hreflang and language-aware pages in a real browser.
import { test, expect } from '@playwright/test';

test.use( { locale: 'pl-PL' } );

test( 'pages carry lang, hreflang and a switcher that follows translations', async ( { page } ) => {
	await page.goto( '/kontakt/' );
	await expect( page.locator( 'html' ) ).toHaveAttribute( 'lang', 'pl-PL' );
	await expect( page.locator( 'link[rel="alternate"][hreflang="de"]' ) ).toHaveAttribute( 'href', 'http://127.0.0.1:8899/de/kontakt/' );
	await expect( page.locator( 'link[rel="alternate"][hreflang="x-default"]' ) ).toHaveAttribute( 'href', 'http://127.0.0.1:8899/kontakt/' );
	await expect( page.locator( 'link[rel="alternate"][hreflang="en"]' ) ).toHaveCount( 0 );

	const switcher = page.locator( 'nav.mg-multilang-switcher' ).first();
	await expect( switcher.locator( 'a[hreflang="de"]' ) ).toHaveAttribute( 'href', 'http://127.0.0.1:8899/de/kontakt/' );
	// No English page: the English link falls back to the English home page.
	await expect( switcher.locator( 'a[hreflang="en"]' ) ).toHaveAttribute( 'href', 'http://127.0.0.1:8899/en/' );
	await expect( switcher.locator( '[aria-current="true"]' ) ).toHaveAttribute( 'hreflang', 'pl' );

	await switcher.locator( 'a[hreflang="de"]' ).click();
	await expect( page ).toHaveURL( 'http://127.0.0.1:8899/de/kontakt/' );
	await expect( page.locator( 'html' ) ).toHaveAttribute( 'lang', 'de-DE' );
	await expect( page.getByText( 'Schreib uns' ) ).toBeVisible();
	const cookies = await page.context().cookies();
	expect( cookies.find( ( c ) => c.name === 'mlang' )?.value ).toBe( 'de' );
} );

test( 'front page translations live on the language homes', async ( { page } ) => {
	await page.goto( '/en/' );
	await expect( page.getByText( 'Welcome to HBGO' ) ).toBeVisible();
	await expect( page ).toHaveTitle( /HBGO \(English\)/ );
	await page.goto( '/de/' );
	await expect( page.getByText( 'Willkommen bei HBGO' ) ).toBeVisible();
} );

test( 'the switcher escapes the search query and never expands shortcodes', async ( { page } ) => {
	await page.goto( '/en/?s=' + encodeURIComponent( '[gallery]"><script>window.__x=1</script>' ) );
	expect( await page.evaluate( () => window.__x ) ).toBeUndefined();
	const html = await page.content();
	expect( html ).not.toContain( '<script>window.__x' );
} );

test.describe( 'with a German browser', () => {
	test.use( { locale: 'de-DE' } );
	test( 'a first visit of / lands on /de/ and the choice is remembered', async ( { page } ) => {
		await page.goto( '/' );
		await expect( page ).toHaveURL( 'http://127.0.0.1:8899/de/' );
		await page.locator( 'nav.mg-multilang-switcher a[hreflang="pl"]' ).first().click();
		await expect( page ).toHaveURL( 'http://127.0.0.1:8899/' );
		await page.goto( '/' );
		await expect( page ).toHaveURL( 'http://127.0.0.1:8899/' );
	} );
} );
