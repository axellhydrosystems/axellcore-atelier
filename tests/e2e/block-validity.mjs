// Opens posts in the block editor and fails when a block is invalid or the page errors.
// Usage: node tests/e2e/block-validity.mjs <base-url> <post-id>...   (needs the Studio auto-login route)
import { chromium } from 'playwright-core';

const [ base, ...ids ] = process.argv.slice( 2 );
if ( ! base || ! ids.length ) {
	console.error( 'usage: block-validity.mjs <base-url> <post-id>...' );
	process.exit( 2 );
}
const browser = await chromium.launch( { channel: 'chrome' } );
const page = await ( await browser.newContext( { viewport: { width: 1400, height: 900 } } ) ).newPage();
const errors = [];
page.on( 'pageerror', ( e ) => errors.push( String( e ).slice( 0, 160 ) ) );
await page.goto( `${ base }/studio-auto-login?redirect_to=%2Fwp-admin%2F` );
let failed = false;
for ( const id of ids ) {
	await page.goto( `${ base }/wp-admin/post.php?post=${ id }&action=edit` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlocks().length > 0, null, { timeout: 90000 } );
	await page.waitForTimeout( 3000 );
	const r = await page.evaluate( () => {
		const walk = ( bs ) => bs.reduce( ( a, b ) => {
			const c = walk( b.innerBlocks );
			return { n: a.n + 1 + c.n, bad: [ ...a.bad, ...( b.isValid ? [] : [ b.name ] ), ...c.bad ] };
		}, { n: 0, bad: [] } );
		return walk( wp.data.select( 'core/block-editor' ).getBlocks() );
	} );
	console.log( id, 'blocks', r.n, 'invalid', r.bad.length, r.bad.slice( 0, 5 ).join( ',' ) );
	failed ||= r.bad.length > 0;
}
console.log( 'page errors', errors.length, errors[ 0 ] || '' );
await browser.close();
process.exit( failed || errors.length ? 1 : 0 );
