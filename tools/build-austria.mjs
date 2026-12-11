// Boundaries: https://data.statistik.gv.at/web/meta.jsp?dataset=OGDEXT_GEM_1 (shape file ZIP)
// Usage: node tools/build-austria.mjs <boundaries.zip> <places.json> <base.json> [codelist.csv]

import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';

const MAPSHAPER = 'mapshaper@0.8.16';
const SIMPLIFY_INTERVAL = '150'; // metres

const [ input, output, baseOutput, codeList ] = process.argv.slice( 2 );
if ( !input || !output || !baseOutput ) {
	console.error( 'Usage: node tools/build-austria.mjs <boundaries.zip> <places.json> <base.json> [codelist.csv]' );
	process.exit( 1 );
}

execFileSync( 'npx', [
	'--yes', '--package', MAPSHAPER, 'mapshaper',
	'-i', input, 'name=gemeinden',
	'-rename-fields', 'iso=g_id,name=g_name',
	'-filter-fields', 'iso,name',
	// simplify before projecting, while the unit is still metres
	'-simplify', `interval=${ SIMPLIFY_INTERVAL }`, 'keep-shapes',
	'-clean',
	'-each', 'state = iso.charAt(0)',
	'-dissolve', 'state', '+', 'name=aut',
	'-filter-fields', 'target=gemeinden', 'iso,name',
	'-target', 'gemeinden',
	// Vienna only comes as districts: merge them into an additional shape
	'-filter', 'iso.charAt(0) === "9"', '+', 'name=wien',
	'-dissolve', 'target=wien',
	'-each', 'iso = "90001", name = "Wien"', 'target=wien',
	'-merge-layers', 'target=wien,gemeinden', 'name=gemeinden',
	'-proj', 'wgs84', 'target=*',
	'-o', 'target=gemeinden', 'format=topojson', 'quantization=10000', output,
	'-o', 'target=aut', 'format=topojson', 'quantization=10000', baseOutput
], { stdio: 'inherit' } );

const topology = JSON.parse( readFileSync( output, 'utf8' ) );
const geometries = topology.objects.gemeinden.geometries;

// later shapes are drawn on top, so Vienna has to precede its districts
geometries.sort( ( a, b ) => a.properties.iso.localeCompare( b.properties.iso ) );
writeFileSync( output, JSON.stringify( topology ) );

const errors = [];
const codes = new Set( geometries.map( ( g ) => g.properties.iso ) );
const states = JSON.parse( readFileSync( baseOutput, 'utf8' ) ).objects.aut.geometries;
if ( states.length !== 9 || states.some( ( g ) => !g.type ) ) {
	errors.push( 'the base map does not have nine federal states' );
}
if ( codes.size !== geometries.length ) {
	errors.push( 'codes are not unique' );
}
if ( geometries.some( ( g ) => !g.type || !/^\d{5}$/.test( g.properties.iso ) || !g.properties.name ) ) {
	errors.push( 'there are entries without shape, name or five digit code' );
}
if ( !codes.has( '90001' ) ) {
	errors.push( 'Vienna (90001) is missing' );
}

const [ minX, minY ] = topology.transform.translate;
const maxX = minX + topology.transform.scale[ 0 ] * 9999;
const maxY = minY + topology.transform.scale[ 1 ] * 9999;
if ( minX < 9 || maxX > 18 || minY < 46 || maxY > 50 ) {
	errors.push( `unexpected extent ${ [ minX, minY, maxX, maxY ].join( ', ' ) }` );
}

if ( codeList ) {
	const bytes = readFileSync( codeList );
	let text = bytes.toString( 'utf8' );
	if ( text.includes( '\uFFFD' ) ) {
		text = bytes.toString( 'latin1' );
	}
	const listed = new Set( [ '90001' ] );
	for ( const line of text.split( /\r?\n/ ) ) {
		const [ code, , subCode ] = line.split( ';' );
		if ( /^\d{5}$/.test( code ) ) {
			listed.add( code === '90001' ? subCode : code );
		}
	}
	const noShape = [ ...listed ].filter( ( c ) => !codes.has( c ) );
	const notListed = [ ...codes ].filter( ( c ) => !listed.has( c ) );
	if ( noShape.length ) {
		errors.push( 'listed codes without a shape: ' + noShape.join( ', ' ) );
	}
	if ( notListed.length ) {
		errors.push( 'shapes whose code is not listed: ' + notListed.join( ', ' ) );
	}
}

console.log( `${ output }: ${ geometries.length } places` );
if ( errors.length ) {
	console.error( 'Check the result:\n- ' + errors.join( '\n- ' ) );
	process.exit( 1 );
}
