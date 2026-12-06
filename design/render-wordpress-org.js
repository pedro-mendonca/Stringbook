/**
 * Renders the WordPress.org images from their sources:
 * - .wordpress-org/icon.svg to icon-64x64.png, icon-128x128.png,
 *   icon-256x256.png and icon-512x512.png;
 * - design/banner.html to banner-1544x500.png and banner-772x250.png;
 * - design/social-preview.html to design/social-preview.png (the GitHub
 *   repository's social preview, uploaded by hand; not deployed).
 *
 * Run it with `npm run build:wordpress-org`. CHROME_PATH, when set, is the
 * browser to use instead of Playwright's own.
 */
const path = require( 'path' );
const { chromium } = require( '@playwright/test' );

const root = path.resolve( __dirname, '..' );
const out = path.join( root, '.wordpress-org' );
const url = ( file ) => 'file://' + file;

const images = [
	...[ 64, 128, 256, 512 ].map( ( size ) => ( {
		source: path.join( out, 'icon.svg' ),
		name: `icon-${ size }x${ size }.png`,
		width: size,
		height: size,
	} ) ),
	...[
		[ 1544, 500 ],
		[ 772, 250 ],
	].map( ( [ width, height ] ) => ( {
		source: path.join( __dirname, 'banner.html' ),
		name: `banner-${ width }x${ height }.png`,
		width,
		height,
	} ) ),
	{
		source: path.join( __dirname, 'social-preview.html' ),
		dir: __dirname,
		name: 'social-preview.png',
		width: 1280,
		height: 640,
	},
];

( async () => {
	const browser = await chromium.launch( {
		executablePath: process.env.CHROME_PATH || undefined,
	} );
	for ( const { source, dir, name, width, height } of images ) {
		const page = await browser.newPage( {
			viewport: { width, height },
			deviceScaleFactor: 1,
		} );
		// The SVG has no width or height, so it fills the viewport.
		await page.goto( url( source ) );
		await page.evaluate( () => document.fonts.ready );
		const file = path.join( dir || out, name );
		await page.screenshot( { path: file } );
		await page.close();
		// eslint-disable-next-line no-console
		console.log( path.relative( root, file ) );
	}
	await browser.close();
} )();
