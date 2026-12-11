declare module '*.scss';
declare module '*.css';

// Not installed: @wordpress/scripts maps it to the wp.serverSideRender global (wp-server-side-render).
declare module '@wordpress/server-side-render' {
	import type { ComponentType } from 'react';
	const ServerSideRender: ComponentType< {
		block: string;
		attributes?: Record< string, unknown >;
	} >;
	export default ServerSideRender;
}
