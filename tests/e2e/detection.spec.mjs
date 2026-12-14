// Browser-language detection and the hbgo.app URL rules, checked on raw HTTP.
import { test, expect } from '@playwright/test';
import { writeFileSync, mkdirSync } from 'node:fs';

const CHROME = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0 Safari/537.36';
const snapshots = {};

// Every call gets its own context, so a cookie set by one response never leaks into the next.
async function head( playwright, path, headers = {} ) {
	const context = await playwright.request.newContext( { baseURL: 'http://127.0.0.1:8899' } );
	const response = await context.get( path, {
		headers: { 'User-Agent': CHROME, ...headers },
		maxRedirects: 0,
	} );
	await response.body();
	snapshots[ `${ path } ${ JSON.stringify( headers ) }` ] = { status: response.status(), headers: response.headers() };
	return response;
}

test.afterAll( () => {
	const dir = process.env.E2E_OUTPUT_DIR || 'test-results';
	mkdirSync( dir, { recursive: true } );
	writeFileSync( `${ dir }/header-snapshots.json`, JSON.stringify( snapshots, null, 2 ) );
} );

test( 'first visit of / with a German browser gets a private 302 to /de/', async ( { playwright, request } ) => {
	const r = await head( playwright, '/', { 'Accept-Language': 'de-DE,de;q=0.9,en;q=0.8' } );
	expect( r.status() ).toBe( 302 );
	expect( r.headers().location ).toBe( 'http://127.0.0.1:8899/de/' );
	expect( r.headers()[ 'cache-control' ] ).toContain( 'no-store' );
	expect( r.headers()[ 'cache-control' ] ).toContain( 'private' );
	expect( r.headers().vary ).toContain( 'Accept-Language' );
	expect( r.headers()[ 'set-cookie' ] ).toMatch( /^mlang=de;/ );
} );

test( 'English browser goes to /en/, Polish and unknown stay on /', async ( { playwright, request } ) => {
	expect( ( await head( playwright, '/', { 'Accept-Language': 'en-US,en;q=0.9' } ) ).headers().location ).toBe( 'http://127.0.0.1:8899/en/' );
	expect( ( await head( playwright, '/', { 'Accept-Language': 'pl-PL,pl;q=0.9' } ) ).status() ).toBe( 200 );
	expect( ( await head( playwright, '/', { 'Accept-Language': 'ja-JP' } ) ).status() ).toBe( 200 );
} );

test( 'a remembered choice wins over the browser language', async ( { playwright, request } ) => {
	const r = await head( playwright, '/', { 'Accept-Language': 'de-DE', Cookie: 'mlang=pl' } );
	expect( r.status() ).toBe( 200 );
	const forged = await head( playwright, '/', { 'Accept-Language': 'pl', Cookie: 'mlang=%22%3E%3Cscript%3E' } );
	expect( forged.status() ).toBe( 200 );
} );

test( 'bots, deep links, query strings and same-site visitors are never redirected', async ( { playwright, request } ) => {
	expect( ( await head( playwright, '/', { 'Accept-Language': 'de', 'User-Agent': 'Mozilla/5.0 (compatible; Googlebot/2.1)' } ) ).status() ).toBe( 200 );
	expect( ( await head( playwright, '/kontakt/', { 'Accept-Language': 'de' } ) ).status() ).toBe( 200 );
	expect( ( await head( playwright, '/?utm_source=x', { 'Accept-Language': 'de' } ) ).status() ).toBe( 200 );
	expect( ( await head( playwright, '/', { 'Accept-Language': 'de', Referer: 'http://127.0.0.1:8899/kontakt/' } ) ).status() ).toBe( 200 );
} );

test( 'hbgo paths keep their addresses: privacy, account deletion, /activate, /.well-known/', async ( { playwright, request } ) => {
	for ( const path of [ '/polityka-prywatnosci/', '/usuniecie-konta/' ] ) {
		const r = await head( playwright, path, { 'Accept-Language': 'en', Cookie: 'mlang=en' } );
		expect( r.status(), path ).toBe( 200 );
		expect( r.headers().location, path ).toBeUndefined();
	}
	for ( const path of [ '/activate/?token=abc', '/activate?token=abc' ] ) {
		const r = await head( playwright, path, { 'Accept-Language': 'de', Cookie: 'mlang=de' } );
		expect( r.headers().location || '', path ).not.toMatch( /\/(en|de)\// );
	}
	const wellKnown = await head( playwright, '/.well-known/assetlinks.json', { 'Accept-Language': 'de', Cookie: 'mlang=de' } );
	expect( wellKnown.status() ).toBe( 200 );
	expect( await wellKnown.text() ).toContain( 'delegate_permission' );
	const missing = await head( playwright, '/.well-known/apple-app-site-association', { 'Accept-Language': 'de', Cookie: 'mlang=de' } );
	expect( missing.headers().location ).toBeUndefined();
} );

test( 'POST and REST are never redirected', async ( { playwright, request } ) => {
	const post = await request.post( '/', { headers: { 'User-Agent': CHROME, 'Accept-Language': 'de' }, maxRedirects: 0 } );
	expect( post.status() ).not.toBe( 302 );
	const rest = await head( playwright, '/wp-json/mg-multilang/v1/languages', { 'Accept-Language': 'de' } );
	expect( rest.status() ).toBe( 200 );
	const languages = await rest.json();
	expect( languages.map( ( l ) => l.code ) ).toEqual( [ 'pl', 'en', 'de' ] );
	expect( JSON.stringify( languages ) ).not.toContain( 'key' );
} );

test( 'a /pl/ address redirects permanently to the unprefixed one', async ( { playwright, request } ) => {
	const r = await head( playwright, '/pl/kontakt/' );
	expect( r.status() ).toBe( 301 );
	expect( r.headers().location ).toBe( 'http://127.0.0.1:8899/kontakt/' );
} );
