/**
 * Makes every TCP server in a Node process listen on 127.0.0.1 only.
 *
 * WordPress Playground CLI listens on all network interfaces and has no option
 * to change that. Its sites have a known admin login, so anyone on the same
 * network could open them. Loaded with `node --require` through NODE_OPTIONS
 * by parallel-dev.sh, which also checks the result and stops the site if it is
 * still reachable from outside. Remove this file when Playground gets a
 * setting for which address to listen on.
 */

const net = require( 'net' );

const HOST = '127.0.0.1';
const originalListen = net.Server.prototype.listen;

net.Server.prototype.listen = function ( ...args ) {
	const [ target ] = args;
	const isOptions = target !== null && typeof target === 'object';

	// Sockets on disk and already open handles are not on the network:
	// listen( '/path' ), listen( { path } ), listen( { fd } ), listen( handle ).
	const isPath = typeof target === 'string' && ! /^\d+$/.test( target );
	const isOtherObject = isOptions && target.port === undefined;

	if ( isPath || isOtherObject ) {
		return originalListen.apply( this, args );
	}

	// listen( { port } ), listen( port ), and listen() which picks a free port.
	const callback = args.find( ( arg ) => typeof arg === 'function' );
	const port = typeof target === 'function' ? 0 : Number( target ?? 0 );
	const options = isOptions ? { ...target } : { port };

	return originalListen.call( this, { ...options, host: HOST }, callback );
};
