// Checks every tracked Markdown file in the current repo: relative links, heading anchors and `path:line` references,
// and that each workflow input table matches the workflow its section calls. Prints one line per problem.
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, extname, join, normalize } from 'node:path';

const problems = [];
const tracked = execFileSync( 'git', [ 'ls-files' ], { encoding: 'utf8' } ).split( '\n' ).filter( Boolean );
const paths = new Set( tracked );
for ( const file of tracked ) {
	for ( let dir = dirname( file ); dir !== '.'; dir = dirname( dir ) ) {
		paths.add( dir );
	}
}
const extensions = new Set( tracked.map( extname ) );
const read = ( file ) => readFileSync( file, 'utf8' );

// Blanks the lines of fenced code blocks, so line numbers stay the same.
function prose( text ) {
	let fence = '';
	return text
		.split( '\n' )
		.map( ( line ) => {
			const mark = line.match( /^\s*(`{3,}|~{3,})(.*)$/ );
			if ( fence ) {
				if ( mark && mark[ 1 ].startsWith( fence ) && ! mark[ 2 ].trim() ) {
					fence = '';
				}
				return '';
			}
			fence = mark?.[ 1 ] ?? '';
			return fence ? '' : line;
		} )
		.join( '\n' );
}

// GitHub's heading anchors: lowercase, punctuation dropped, spaces to hyphens, repeats numbered.
function anchors( file ) {
	const seen = new Map();
	const found = new Set();
	for ( const [ , heading ] of prose( read( file ) ).matchAll( /^#{1,6}\s+(.+?)\s*#*$/gm ) ) {
		const slug = heading
			.replace( /\[([^\]]*)\]\([^)]*\)/g, '$1' )
			.toLowerCase()
			.replace( /[^\p{L}\p{N}\p{M}_\- ]/gu, '' )
			.replace( / /g, '-' );
		const count = seen.get( slug ) ?? 0;
		seen.set( slug, count + 1 );
		found.add( count ? `${ slug }-${ count }` : slug );
	}
	return found;
}

function checkLinks( file, text ) {
	for ( const [ , url ] of text.replace( /`[^`\n]*`/g, '' ).matchAll( /\[[^\]]*\]\(([^)\s]+)[^)]*\)/g ) ) {
		if ( /^[a-z]+:/i.test( url ) ) {
			continue;
		}
		const [ target, anchor ] = url.split( '#' );
		const path = target ? normalize( join( dirname( file ), target ) ).replace( /\/$/, '' ) : file;
		if ( ! paths.has( path ) ) {
			problems.push( `${ file }: ${ url } is not a tracked file` );
		} else if ( anchor && path.endsWith( '.md' ) && ! anchors( path ).has( anchor ) ) {
			problems.push( `${ file }: ${ url } has no such heading` );
		}
	}
	for ( const [ , path, line ] of text.matchAll( /`([\w./-]+\.\w+):(\d+)`/g ) ) {
		// A host and port, such as 127.0.0.1:8888, has neither a folder nor a known file extension.
		if ( ! path.includes( '/' ) && ! extensions.has( extname( path ) ) ) {
			continue;
		}
		if ( ! tracked.includes( path ) || line < 1 || line > read( path ).replace( /\n$/, '' ).split( '\n' ).length ) {
			problems.push( `${ file }: ${ path }:${ line } does not exist` );
		}
	}
}

const workflows = new Map();
for ( const file of tracked.filter( ( path ) => /^\.github\/workflows\/[^/]+\.ya?ml$/.test( path ) ) ) {
	const inputs = JSON.parse( execFileSync( 'yq', [ '-o', 'json', '(.on | select(tag == "!!map") | .workflow_call.inputs) // {}', file ], { encoding: 'utf8' } ) );
	if ( Object.keys( inputs ).length ) {
		workflows.set( file, inputs );
	}
}

// Splits the raw text at its headings, ignoring comments inside code blocks.
function sections( text ) {
	const lines = text.split( '\n' );
	const found = [ [] ];
	prose( text ).split( '\n' ).forEach( ( line, i ) => {
		if ( /^#{1,6} /.test( line ) ) {
			found.push( [] );
		}
		found.at( -1 ).push( lines[ i ] );
	} );
	return found.map( ( section ) => section.join( '\n' ) );
}

// An empty default is described in words, so only its row is required.
function checkInputs( file, text ) {
	for ( const section of sections( text ) ) {
		const table = section.match( /^\| Input \| Default \|.*\n\|[-| ]+\n((?:\|.*(?:\n|$))*)/m );
		const workflow = section.match( /uses: \S*?(\.github\/workflows\/[\w.-]+)@/ )?.[ 1 ];
		if ( ! table || ! workflows.has( workflow ) ) {
			continue;
		}
		const inputs = workflows.get( workflow );
		workflows.delete( workflow );
		const rows = new Map( [ ...table[ 1 ].matchAll( /^\| `([^`]+)` \| (.*?) \|/gm ) ].map( ( row ) => [ row[ 1 ], row[ 2 ] ] ) );
		for ( const [ name, { default: value } ] of Object.entries( inputs ) ) {
			if ( ! rows.has( name ) ) {
				problems.push( `${ file }: ${ workflow } input ${ name } has no row` );
			} else if ( value !== undefined && value !== '' && rows.get( name ) !== `\`${ value }\`` ) {
				problems.push( `${ file }: ${ workflow } input ${ name } defaults to ${ value }, not ${ rows.get( name ) }` );
			}
		}
		for ( const name of rows.keys() ) {
			if ( ! ( name in inputs ) ) {
				problems.push( `${ file }: ${ workflow } has no input ${ name }` );
			}
		}
	}
}

for ( const file of tracked.filter( ( path ) => path.endsWith( '.md' ) ) ) {
	checkLinks( file, prose( read( file ) ) );
	checkInputs( file, read( file ) );
}
for ( const workflow of workflows.keys() ) {
	problems.push( `${ workflow } has inputs but no input table` );
}
if ( problems.length ) {
	console.log( problems.join( '\n' ) );
	process.exitCode = 1;
}
