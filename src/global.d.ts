declare module '*.scss';
declare module '*.css';

// Not installed: @wordpress/scripts maps it to the wp.serverSideRender global (wp-server-side-render).
declare module '@wordpress/server-side-render' {
	// eslint-disable-next-line import/no-extraneous-dependencies
	import type { ComponentType } from 'react';
	const ServerSideRender: ComponentType< {
		block: string;
		attributes?: Record< string, unknown >;
	} >;
	export default ServerSideRender;
}

// Not installed: @wordpress/scripts maps them to the wp.plugins and wp.editor globals.
declare module '@wordpress/plugins' {
	export function registerPlugin(
		name: string,
		settings: { render: () => JSX.Element | null }
	): void;
}
declare module '@wordpress/editor' {
	// eslint-disable-next-line import/no-extraneous-dependencies
	import type { ComponentType, ReactNode } from 'react';
	export const PluginDocumentSettingPanel: ComponentType< {
		name: string;
		title: string;
		className?: string;
		children?: ReactNode;
	} >;
}
