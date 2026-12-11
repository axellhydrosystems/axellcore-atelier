/**
 * axell/regulation-action ("Regulation button"): one icon button of the
 * regulation. A dynamic block (render.php) whose icon is an inner core/icon
 * block (the icon library's); in the editor a preview that looks like the
 * front end and is not clickable (the block root stays selectable).
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import {
	InnerBlocks,
	InspectorControls,
	PanelColorSettings,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { useDispatch, useSelect } from '@wordpress/data';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import { useEffect } from '@wordpress/element';
import { button as buttonIcon } from '@wordpress/icons';
import metadata from './block.json';
import { buttonStyle, type Attributes as LookAttributes } from './button-style';

type Action = 'pdf' | 'close' | 'page';
type Attributes = LookAttributes & {
	action: Action;
	label: string;
};

// The icon block each action starts with (the icon library's).
const DEFAULT_ICON: Record< Action, string > = {
	pdf: 'axellcore/file',
	close: 'axellcore/close',
	page: 'axellcore/external',
};

function labels(): Record< Action, string > {
	return {
		pdf: __( 'Open PDF', 'axellcore-atelier' ),
		close: __( 'Close', 'axellcore-atelier' ),
		page: __( 'Open in a new tab', 'axellcore-atelier' ),
	};
}

function toOptions( texts: Record< string, string > ) {
	return Object.entries( texts ).map( ( [ value, label ] ) => ( {
		value,
		label,
	} ) );
}

function Edit( {
	attributes,
	setAttributes,
	clientId,
}: {
	attributes: Attributes;
	setAttributes: ( next: Partial< Attributes > ) => void;
	clientId: string;
} ) {
	const { action, label, style = {} } = attributes;
	const hover = style[ ':hover' ] ?? {};
	const { updateBlockAttributes } = useDispatch( 'core/block-editor' );
	const iconBlockId = useSelect(
		( select ) =>
			(
				select( 'core/block-editor' ) as {
					getBlocks: ( id: string ) => { clientId: string }[];
				}
			 ).getBlocks( clientId )[ 0 ]?.clientId,
		[ clientId ]
	);
	const innerBlocksProps = useInnerBlocksProps(
		{ style: { display: 'contents' } },
		{
			templateLock: 'all',
		}
	);
	// Merges one change into style[':hover'], keeping the rest of the style.
	const setHover = ( change: {
		color?: { text?: string; background?: string };
		border?: { color?: string };
	} ) =>
		setAttributes( {
			style: {
				...style,
				':hover': {
					...hover,
					color: { ...hover.color, ...change.color },
					border: { ...hover.border, ...change.border },
				},
			},
		} );
	// A new button gets its action's text as its own label.
	useEffect( () => {
		if ( ! label ) {
			setAttributes( { label: labels()[ action ] } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
	const blockProps = useBlockProps( {
		className: 'aa-regulation-action-preview',
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Button', 'axellcore-atelier' ) }>
					<SelectControl
						label={ __( 'Action', 'axellcore-atelier' ) }
						value={ action }
						options={ toOptions( labels() ) }
						onChange={ ( value ) => {
							// The label is each block's own; it follows the action's text
							// only while it still is the previous action's.
							setAttributes( {
								action: value as Action,
								...( ! label || label === labels()[ action ]
									? { label: labels()[ value as Action ] }
									: {} ),
							} );
							// The action's own icon, which can be changed on the icon block.
							if ( iconBlockId ) {
								updateBlockAttributes( iconBlockId, {
									icon: DEFAULT_ICON[ value as Action ],
								} );
							}
						} }
					/>
					<TextControl
						label={ __( 'Label', 'axellcore-atelier' ) }
						value={ label }
						onChange={ ( value ) =>
							setAttributes( { label: value } )
						}
					/>
				</PanelBody>
				{ /*
				 * WORKAROUND, until Gutenberg offers pseudo-states to any block:
				 * this panel writes the hover look as `style[':hover']`, the
				 * native shape (see button-style.ts for the migration).
				 */ }
				<PanelColorSettings
					title={ __( 'Hover', 'axellcore-atelier' ) }
					colorSettings={ [
						{
							label: __( 'Hover text', 'axellcore-atelier' ),
							value: hover.color?.text ?? '',
							onChange: ( value?: string ) =>
								setHover( { color: { text: value } } ),
						},
						{
							label: __(
								'Hover background',
								'axellcore-atelier'
							),
							value: hover.color?.background ?? '',
							onChange: ( value?: string ) =>
								setHover( { color: { background: value } } ),
						},
						{
							label: __( 'Hover border', 'axellcore-atelier' ),
							value: hover.border?.color ?? '',
							onChange: ( value?: string ) =>
								setHover( { border: { color: value } } ),
						},
					] }
				/>
			</InspectorControls>
			<div { ...blockProps }>
				<span
					className="aa-icon-btn"
					style={ buttonStyle( attributes ) }
				>
					<div { ...innerBlocksProps } />
					<span className="aa-icon-btn__tip">{ label }</span>
				</span>
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	icon: buttonIcon,
	// The block type's template (allowedBlocks and parent are in block.json).
	template: [ [ 'core/icon', { icon: DEFAULT_ICON.pdf } ] ],
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} as unknown as Parameters< typeof registerBlockType >[ 1 ] );
