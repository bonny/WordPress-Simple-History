#!/usr/bin/env node
/**
 * Tiny localhost helper for parallel-dev: lets the WP admin bar inside
 * Playground instances open the current worktree in local macOS apps.
 *
 *   GET /open?app=fork|vscode|zed|iterm|finder&path=/absolute/path&token=<secret>
 *   GET /sites?token=<secret>
 *   GET /ping
 *
 * Started by scripts/parallel-dev.sh (helper start) as:
 *   node parallel-dev-helper.js <port> <token> <root> [<root>...]
 *
 * Binds 127.0.0.1 only. Requests must carry the shared token (baked into
 * each instance via the SH_DEV_HELPER_TOKEN constant) so arbitrary web
 * pages can't trigger /open. Paths outside the allowed roots and apps
 * outside the whitelist are rejected; all rejections share one status so
 * responses don't leak filesystem layout.
 */

const http = require( 'http' );
const fs = require( 'fs' );
const path = require( 'path' );
const net = require( 'net' );
const { execFile } = require( 'child_process' );

const [ portArg, TOKEN, ...rootArgs ] = process.argv.slice( 2 );

const PORT = parseInt( portArg, 10 );

if ( ! PORT || ! TOKEN || rootArgs.length === 0 ) {
	// eslint-disable-next-line no-console
	console.error(
		'Usage: parallel-dev-helper.js <port> <token> <root> [<root>...] — start via scripts/parallel-dev.sh helper start'
	);
	process.exit( 1 );
}

const ROOTS = rootArgs
	.map( ( p ) => {
		try {
			return fs.realpathSync( p );
		} catch ( e ) {
			return null;
		}
	} )
	.filter( Boolean );

const APPS = {
	fork: ( p ) => [ '-a', 'Fork', p ],
	vscode: ( p ) => [ '-a', 'Visual Studio Code', p ],
	zed: ( p ) => [ '-a', 'Zed', p ],
	iterm: ( p ) => [ '-a', 'iTerm', p ],
	finder: ( p ) => [ p ],
};

// The first root is the main Simple History checkout (see helper_start in
// parallel-dev.sh); its worktrees each record their instance here.
const WORKTREES_DIR = path.join( ROOTS[ 0 ] || '', '.claude', 'worktrees' );

/**
 * Whether something accepts connections on a local port. A live pid alone is
 * not enough: .playground.json outlives a crash, and pids get recycled.
 *
 * @param {number} port
 * @return {Promise<boolean>} True if the port answers within the timeout.
 */
const portOpen = ( port ) =>
	new Promise( ( resolve ) => {
		const socket = net.connect( { port, host: '127.0.0.1' } );
		const done = ( result ) => {
			socket.destroy();
			resolve( result );
		};

		socket.setTimeout( 300, () => done( false ) );
		socket.once( 'connect', () => done( true ) );
		socket.once( 'error', () => done( false ) );
	} );

/**
 * Running Playground instances, one per parallel-dev worktree.
 *
 * @return {Promise<Array<Object>>} Worktree sites that answer on their port.
 */
const worktreeSites = async () => {
	let slugs = [];

	try {
		slugs = fs.readdirSync( WORKTREES_DIR );
	} catch ( e ) {
		return [];
	}

	const sites = await Promise.all(
		slugs.map( async ( slug ) => {
			let state;

			try {
				state = JSON.parse(
					fs.readFileSync(
						path.join( WORKTREES_DIR, slug, '.playground.json' ),
						'utf8'
					)
				);
			} catch ( e ) {
				return null;
			}

			if ( ! state.port || ! state.url || ! ( await portOpen( state.port ) ) ) {
				return null;
			}

			return {
				name: slug,
				branch: state.branch || '',
				url: state.url,
			};
		} )
	);

	return sites.filter( Boolean );
};

const run = ( cmd, args ) =>
	new Promise( ( resolve ) => {
		execFile(
			cmd,
			args,
			{
				timeout: 5000,
				maxBuffer: 10 * 1024 * 1024,
				// nohup'd from a login shell normally, but be explicit so
				// Homebrew/Docker Desktop binaries resolve either way.
				env: {
					...process.env,
					PATH: `${ process.env.PATH || '' }:/usr/local/bin:/opt/homebrew/bin`,
				},
			},
			( err, stdout ) => resolve( err ? '' : stdout )
		);
	} );

/**
 * Running WordPress containers from the docker test stack (and any other
 * container with "wordpress" in its name that publishes port 80).
 *
 * @return {Promise<Array<Object>>} Docker sites, sorted by name.
 */
const dockerSites = async () => {
	const names = ( await run( 'docker', [ 'ps', '--format', '{{.Names}}' ] ) )
		.split( '\n' )
		.map( ( n ) => n.trim() )
		.filter( ( n ) => n.includes( 'wordpress' ) );

	if ( names.length === 0 ) {
		return [];
	}

	let containers = [];

	try {
		containers = JSON.parse( await run( 'docker', [ 'inspect', ...names ] ) );
	} catch ( e ) {
		return [];
	}

	return containers
		.map( ( c ) => {
			const env = ( c.Config && c.Config.Env ) || [];
			const home = env.find( ( e ) => e.startsWith( 'WP_HOME=' ) );
			const bindings =
				( c.NetworkSettings &&
					c.NetworkSettings.Ports &&
					c.NetworkSettings.Ports[ '80/tcp' ] ) ||
				[];
			const hostPort = bindings.length ? bindings[ 0 ].HostPort : '';

			let url = home ? home.slice( 'WP_HOME='.length ) : '';

			if ( ! url && hostPort ) {
				url = `http://localhost:${ hostPort }`;
			}

			if ( ! url ) {
				return null;
			}

			const labels = ( c.Config && c.Config.Labels ) || {};

			return {
				name:
					labels[ 'com.docker.compose.service' ] ||
					c.Name.replace( /^\//, '' ),
				url,
			};
		} )
		.filter( Boolean )
		.sort( ( a, b ) => a.name.localeCompare( b.name ) );
};

// The docker site that serves the main checkout, listed first among the
// worktrees so switching back to main is in the same menu.
const MAIN_SERVICE = 'wordpress_mariadb';

/**
 * Branch checked out in the main repo, read from .git/HEAD.
 *
 * @return {string} Branch name, short hash when detached, or ''.
 */
const mainBranch = () => {
	try {
		const head = fs
			.readFileSync( path.join( ROOTS[ 0 ], '.git', 'HEAD' ), 'utf8' )
			.trim();

		return head.startsWith( 'ref: refs/heads/' )
			? head.slice( 'ref: refs/heads/'.length )
			: head.slice( 0, 7 );
	} catch ( e ) {
		return '';
	}
};

// docker inspect over ~25 containers takes a moment; menus open often.
let sitesCache = { at: 0, body: '' };

const sendSites = async ( res ) => {
	if ( Date.now() - sitesCache.at > 15000 ) {
		const [ worktrees, docker ] = await Promise.all( [
			worktreeSites(),
			dockerSites(),
		] );

		const main = docker.find( ( site ) => site.name === MAIN_SERVICE );

		if ( main ) {
			const branch = mainBranch();

			worktrees.unshift( {
				name: branch ? `main checkout (${ branch })` : 'main checkout',
				branch,
				url: main.url,
			} );
		}

		sitesCache = {
			at: Date.now(),
			body: JSON.stringify( { worktrees, docker } ),
		};
	}

	res.setHeader( 'Content-Type', 'application/json' );
	res.end( sitesCache.body );
};

const deny = ( res ) => {
	res.statusCode = 403;
	res.end( 'denied' );
};

const server = http.createServer( ( req, res ) => {
	const url = new URL( req.url, 'http://127.0.0.1' );

	res.setHeader( 'Access-Control-Allow-Origin', '*' );

	if ( url.pathname === '/ping' ) {
		res.end( 'pong' );
		return;
	}

	const token = url.searchParams.get( 'token' );

	if ( url.pathname === '/sites' ) {
		if ( token !== TOKEN ) {
			deny( res );
			return;
		}

		sendSites( res );
		return;
	}

	if ( url.pathname !== '/open' ) {
		deny( res );
		return;
	}

	const app = url.searchParams.get( 'app' );
	const target = url.searchParams.get( 'path' );

	if ( token !== TOKEN || ! Object.hasOwn( APPS, app ) || ! target ) {
		deny( res );
		return;
	}

	let real;

	try {
		real = fs.realpathSync( target );
	} catch ( e ) {
		deny( res );
		return;
	}

	const allowed = ROOTS.some(
		( root ) => real === root || real.startsWith( root + path.sep )
	);

	if ( ! allowed ) {
		deny( res );
		return;
	}

	execFile( 'open', APPS[ app ]( real ), ( err ) => {
		if ( err ) {
			// eslint-disable-next-line no-console
			console.error( `open failed for app=${ app }: ${ err.message }` );
		}
	} );

	res.end( 'ok' );
} );

server.listen( PORT, '127.0.0.1', () => {
	// eslint-disable-next-line no-console
	console.log(
		`parallel-dev helper listening on 127.0.0.1:${ PORT }; roots: ${ ROOTS.join(
			', '
		) }`
	);
} );
