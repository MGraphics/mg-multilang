// The admin side: Polish UI, language list and the editor's translation panel.
import { test, expect } from '@playwright/test';

async function login( page ) {
	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'admin' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );
}

test( 'the settings screen is in Polish and never shows a DeepL key', async ( { page } ) => {
	await login( page );
	await page.goto( '/wp-admin/admin.php?page=mg-multilang' );
	await expect( page.getByRole( 'heading', { name: 'Skonfigurowane języki' } ) ).toBeVisible();
	await expect( page.locator( 'table.mg-multilang-languages tbody tr' ) ).toHaveCount( 3 );
	await page.goto( '/wp-admin/admin.php?page=mg-multilang&tab=settings' );
	await expect( page.getByText( 'Brak klucza' ) ).toBeVisible();
	await expect( page.locator( 'input[name="detect"][value="server"]' ) ).toBeChecked();
} );

test( 'saving settings needs the form nonce', async ( { page } ) => {
	await login( page );
	const response = await page.request.post( '/wp-admin/admin-post.php', {
		form: { action: 'mg_multilang_save_settings', section: 'general', detect: 'off' },
	} );
	expect( response.status() ).toBe( 403 );
	await page.goto( '/wp-admin/admin.php?page=mg-multilang&tab=settings' );
	await expect( page.locator( 'input[name="detect"][value="server"]' ) ).toBeChecked();
} );

test( 'pages list shows languages and the editor creates a linked translation', async ( { page } ) => {
	await login( page );
	await page.goto( '/wp-admin/edit.php?post_type=page' );
	const row = page.locator( 'tr', { has: page.getByRole( 'link', { name: 'Polityka prywatności', exact: true } ) } );
	await expect( row.locator( '.mg-multilang-pill.is-own' ) ).toHaveText( 'PL' );
	const add = row.locator( 'a.mg-multilang-pill.is-missing', { hasText: '+EN' } );
	const href = await add.getAttribute( 'href' );
	expect( href ).toContain( 'mlang_from=' );

	await page.goto( href );
	const dialog = page.getByRole( 'dialog' );
	if ( await dialog.isVisible().catch( () => false ) ) {
		await page.keyboard.press( 'Escape' );
	}
	// The panel links the new draft to the source and reloads the editor.
	await page.waitForURL( /post\.php\?post=\d+&action=edit/, { timeout: 30000 } );
	const id = new URL( page.url() ).searchParams.get( 'post' );
	const info = await page.evaluate( async ( postId ) => {
		const r = await window.wp.apiFetch( { path: `/mg-multilang/v1/posts/${ postId }/translations` } );
		return r;
	}, id );
	expect( info.lang ).toBe( 'en' );
	expect( info.translations.pl.title ).toBe( 'Polityka prywatności' );
} );
