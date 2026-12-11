/**
 * Registration only: the dialog is added after the application form on
 * render (Regulation::append_dialog()), never inserted in the editor.
 */
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import './style.scss';

registerBlockType( metadata.name, {
	...metadata,
	icon: 'media-document',
	edit: () => null,
	save: () => null,
} as Parameters< typeof registerBlockType >[ 1 ] );
