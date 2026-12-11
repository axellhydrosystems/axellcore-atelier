import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import Edit from './edit';
import save from './save';
import icon from './icon';
import type { FormCheckAttributes } from './types';
import './style.scss';

registerBlockType< FormCheckAttributes >( metadata.name, {
	icon,
	edit: Edit,
	save,
} as unknown as Parameters<
	typeof registerBlockType< FormCheckAttributes >
>[ 1 ] );
