// Captures a live page for before/after regression: full page, one section crop, boxes, normalized DOM.
// Usage: node shot-url-regression.mjs <url> <width> <outdir> [selector=#experiencias]
// Reveal forced visible, reduced motion, lazy images loaded; fails if a section image did not load.
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';
import fs from 'node:fs';
const S = process.env.HOME + '/.claude/skills/figma-auto-html-merge/scripts';
const req = createRequire( S + '/x.js' );
const { chromium } = req( 'playwright-core' );
const { launchOptions } = await import( pathToFileURL( S + '/browser.mjs' ).href );

const [ url, width, out, selector = '#experiencias' ] = process.argv.slice( 2 );
fs.mkdirSync( out, { recursive: true } );
const browser = await chromium.launch( { ...launchOptions(), args: [ '--disable-gpu' ] } );
const ctx = await browser.newContext( { viewport: { width: Number( width ), height: 900 }, deviceScaleFactor: 1, reducedMotion: 'reduce' } );
const page = await ctx.newPage();
await page.goto( url, { waitUntil: 'load' } );
await page.evaluate( () => document.fonts.ready );
await page.addStyleTag( { content: '.axell-reveal,.axell-reveal>*{opacity:1!important;transform:none!important;transition:none!important}' } );
await page.evaluate( async () => {
	document.querySelectorAll( 'img' ).forEach( ( i ) => { i.loading = 'eager'; } );
	for ( let y = 0; y < document.body.scrollHeight; y += 400 ) {
		window.scrollTo( 0, y );
		await new Promise( ( r ) => setTimeout( r, 60 ) );
	}
	window.scrollTo( 0, 0 );
	await Promise.all( [ ...document.images ].map( ( i ) => i.decode().catch( () => 0 ) ) );
} );
await page.waitForTimeout( 500 );
const bad = await page.evaluate( ( sel ) => [ ...document.querySelectorAll( sel + ' img' ) ].filter( ( i ) => ! ( i.complete && i.naturalWidth > 0 ) ).length, selector );
if ( bad ) {
	console.error( 'images not loaded in section:', bad );
	process.exit( 1 );
}
await page.screenshot( { path: out + '/full.png', fullPage: true, animations: 'disabled' } );
const data = await page.evaluate( ( sel ) => {
	const rect = ( el ) => {
		const r = el.getBoundingClientRect();
		return [ +( r.x + scrollX ).toFixed(2), +( r.y + scrollY ).toFixed(2), +r.width.toFixed(2), +r.height.toFixed(2) ];
	};
	const sec = document.querySelector( sel );
	const boxes = { doc: document.documentElement.scrollHeight, section: rect( sec ), nodes: [] };
	sec.querySelectorAll( 'img,figure,h2,h3,p,li,ul,section,div' ).forEach( ( el ) => {
		boxes.nodes.push( [ el.tagName.toLowerCase(), ( el.textContent || '' ).trim().slice( 0, 24 ), rect( el ) ] );
	} );
	const html = sec.outerHTML
		.replace( /wp-container-[\w-]+/g, 'wp-container-X' )
		.replace( /wp-custom-css-[\w-]+/g, 'wp-custom-css-X' )
		.replace( /"queryId":\d+/g, '"queryId":0' );
	return { boxes, html, box: rect( sec ) };
}, selector );
fs.writeFileSync( out + '/boxes.json', JSON.stringify( data.boxes, null, 1 ) );
fs.writeFileSync( out + '/dom.html', data.html );
const [ x, y, w, h ] = data.box;
await page.screenshot( { path: out + '/section.png', fullPage: true, animations: 'disabled', clip: { x, y, width: w, height: h } } );
await browser.close();
console.log( out, 'doc', data.boxes.doc, 'section', data.boxes.section.join( ',' ) );
