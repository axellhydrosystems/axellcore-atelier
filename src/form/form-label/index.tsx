import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import Edit from './edit';
import save from './save';
import icon from './icon';
import type { FormLabelAttributes } from './types';
import './style.scss';

registerBlockType< FormLabelAttributes >( metadata.name, {
	icon,
	edit: Edit,
	save,
} as unknown as Parameters<
	typeof registerBlockType< FormLabelAttributes >
>[ 1 ] );
