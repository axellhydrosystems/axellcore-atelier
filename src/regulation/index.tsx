/**
 * axell/regulation: the regulation document. Its inner blocks are core
 * groups (cover, chapters, clauses, terms, callout, colophon), headings,
 * paragraphs and lists, plus axell/page-break and axell/regulation-contents;
 * the page and the PDF are rendered from them on the server
 * (Regulation_Markup). The toolbar switches the canvas between the cover
 * and the content, and opens or closes the contents (its summary does not
 * toggle it in the editor); the panel holds the fields the text refers to as
 * {name} placeholders.
 */
import { registerBlockType, registerBlockVariation } from '@wordpress/blocks';
import {
	BlockControls,
	InnerBlocks,
	InspectorControls,
	RichTextToolbarButton,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	ToolbarButton,
	ToolbarGroup,
} from '@wordpress/components';
import { createHigherOrderComponent, useRefEffect } from '@wordpress/compose';
import { useEffect, useRef, useState } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { registerFormatType, toggleFormat } from '@wordpress/rich-text';
import { __, _x } from '@wordpress/i18n';
import metadata from './block.json';
import './editor.scss';

type Attributes = Record< string, string | undefined >;

type Field = {
	attribute: string;
	label: string;
	type?: 'date' | 'text';
};

const fields = (): Field[] => [
	{
		attribute: 'company',
		label: _x( 'Company', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'document',
		label: _x( 'Document', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'edition',
		label: _x( 'Edition', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'year',
		label: _x( 'Year', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'date',
		label: _x( 'Date', 'regulation field', 'axellcore-atelier' ),
		type: 'date',
	},
	{
		attribute: 'version',
		label: _x( 'Version', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'city',
		label: _x( 'City', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'address',
		label: _x( 'Address', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'state',
		label: _x( 'State', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'postal',
		label: _x( 'Postal code', 'regulation field', 'axellcore-atelier' ),
	},
];

/** The labels of the CSS counters, as on the page (Regulation_Markup). */
const labelStyle = (): Record< string, string > => {
	const css = ( value: string ) =>
		'"' + value.replace( /\\/g, '\\\\' ).replace( /"/g, '\\"' ) + '"';
	return {
		'--label-chapter': css(
			// The space is part of the label (CSS content, as the PHP label).
			// eslint-disable-next-line @wordpress/i18n-no-flanking-whitespace
			_x( 'Chapter ', 'regulation label', 'axellcore-atelier' )
		),
		'--label-clause': css(
			// The space is part of the label (CSS content, as the PHP label).
			// eslint-disable-next-line @wordpress/i18n-no-flanking-whitespace
			_x( 'Clause ', 'regulation label', 'axellcore-atelier' )
		),
		'--label-clause-sep': css(
			// The space is part of the label (CSS content, as the PHP label).
			// eslint-disable-next-line @wordpress/i18n-no-flanking-whitespace
			_x( ' — ', 'regulation label', 'axellcore-atelier' )
		),
		'--label-terms': css(
			_x( 'Terms', 'regulation contents label', 'axellcore-atelier' )
		),
	};
};

/*
 * Whether the contents' collapse is open in the editor: one value for the
 * toolbar of the regulation, of the collapse and of the contents list.
 */
let contentsOpenValue = false;
const contentsListeners = new Set< () => void >();
const setContentsOpen = ( open: boolean ) => {
	contentsOpenValue = open;
	contentsListeners.forEach( ( listener ) => listener() );
};
const useContentsOpen = () => {
	const [ open, setOpen ] = useState( contentsOpenValue );
	useEffect( () => {
		const listener = () => setOpen( contentsOpenValue );
		contentsListeners.add( listener );
		listener();
		return () => {
			contentsListeners.delete( listener );
		};
	}, [] );
	return open;
};

function ContentsToggle() {
	const open = useContentsOpen();
	return (
		<ToolbarGroup>
			<ToolbarButton
				isPressed={ open }
				aria-expanded={ open }
				onClick={ () => setContentsOpen( ! open ) }
			>
				{ _x(
					'Expand contents',
					'regulation toolbar',
					'axellcore-atelier'
				) }
			</ToolbarButton>
		</ToolbarGroup>
	);
}

function Edit( {
	attributes,
	setAttributes,
}: {
	attributes: Attributes;
	setAttributes: ( next: Attributes ) => void;
} ) {
	const [ view, setView ] = useState< 'content' | 'cover' >( 'content' );
	const contentsOpen = useContentsOpen();
	const contentsOpenRef = useRef( contentsOpen );
	contentsOpenRef.current = contentsOpen;
	// The contents' collapse (core/details) opens only from the toolbar: a
	// click on its summary places the caret, and any other toggle (the
	// details' own Enter, a selected inner block) is set back.
	const contentsRef = useRefEffect(
		( node: HTMLElement ) => {
			const sync = () =>
				node
					.querySelectorAll< HTMLDetailsElement >(
						'details.toc__details'
					)
					.forEach( ( details ) => {
						if ( details.open !== contentsOpenRef.current ) {
							details.open = contentsOpenRef.current;
						}
					} );
			const onClick = ( event: MouseEvent ) => {
				if (
					( event.target as Element ).closest?.(
						'.toc__details > summary'
					)
				) {
					event.preventDefault();
				}
			};
			const onToggle = ( event: Event ) => {
				if (
					( event.target as Element ).matches?.(
						'details.toc__details'
					)
				) {
					sync();
				}
			};
			const observer = new MutationObserver( sync );
			observer.observe( node, { childList: true, subtree: true } );
			node.addEventListener( 'click', onClick );
			node.addEventListener( 'toggle', onToggle, true );
			sync();
			return () => {
				observer.disconnect();
				node.removeEventListener( 'click', onClick );
				node.removeEventListener( 'toggle', onToggle, true );
			};
		},
		[ contentsOpen ]
	);
	const blockProps = useBlockProps( {
		ref: contentsRef,
		// Both views are the web's reading column (linear.css), full width
		// with its spacing; the cover view shows the cover alone. The
		// printed cover's placed lines are the PDF's (Regulation_Pdf).
		className: `doc hicontrast linear is-view-${ view }`,
		style: labelStyle(),
	} );
	const innerBlocksProps = useInnerBlocksProps(
		{ className: 'regulation' },
		{ templateLock: false }
	);

	return (
		<>
			<BlockControls>
				<ToolbarGroup>
					<ToolbarButton
						isPressed={ 'cover' === view }
						onClick={ () => setView( 'cover' ) }
					>
						{ _x(
							'Cover',
							'regulation view',
							'axellcore-atelier'
						) }
					</ToolbarButton>
					<ToolbarButton
						isPressed={ 'content' === view }
						onClick={ () => setView( 'content' ) }
					>
						{ _x(
							'Content',
							'regulation view',
							'axellcore-atelier'
						) }
					</ToolbarButton>
				</ToolbarGroup>
				{ 'content' === view && <ContentsToggle /> }
			</BlockControls>
			<InspectorControls>
				<PanelBody
					title={ __( 'Fields', 'axellcore-atelier' ) }
					initialOpen
				>
					<p>
						{ __(
							'Shown wherever the text uses them.',
							'axellcore-atelier'
						) }
					</p>
					{ fields().map( ( field ) => (
						<TextControl
							key={ field.attribute }
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type={ field.type ?? 'text' }
							label={ field.label }
							value={ attributes[ field.attribute ] ?? '' }
							onChange={ ( value: string ) =>
								setAttributes( { [ field.attribute ]: value } )
							}
						/>
					) ) }
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<div { ...innerBlocksProps } />
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} as unknown as Parameters< typeof registerBlockType >[ 1 ] );

/*
 * The regulation's sections, as core/group variations: a tag and a class,
 * nothing else (the stylesheets of the page do the rest).
 */
const sections: Array< {
	name: string;
	title: string;
	tagName: string;
	className: string;
} > = [
	{
		name: 'regulation-cover',
		title: _x( 'Regulation cover', 'block variation', 'axellcore-atelier' ),
		tagName: 'header',
		className: 'cover',
	},
	{
		name: 'regulation-chapter',
		title: _x(
			'Regulation chapter',
			'block variation',
			'axellcore-atelier'
		),
		tagName: 'section',
		className: 'chapter',
	},
	{
		name: 'regulation-clause',
		title: _x(
			'Regulation clause',
			'block variation',
			'axellcore-atelier'
		),
		tagName: 'section',
		className: 'clause',
	},
	{
		name: 'regulation-terms',
		title: _x( 'Regulation terms', 'block variation', 'axellcore-atelier' ),
		tagName: 'section',
		className: 'terms',
	},
	{
		name: 'regulation-colophon',
		title: _x(
			'Regulation colophon',
			'block variation',
			'axellcore-atelier'
		),
		tagName: 'footer',
		className: 'colophon',
	},
];

sections.forEach( ( section ) => {
	registerBlockVariation( 'core/group', {
		name: section.name,
		title: section.title,
		scope: [ 'inserter', 'transform' ],
		attributes: {
			tagName: section.tagName,
			className: section.className,
		},
		isActive: ( attrs: Record< string, unknown > ) =>
			typeof attrs.className === 'string' &&
			attrs.className.split( ' ' ).includes( section.className ),
	} );
} );

/*
 * The cover's lines break where their width ends (style.dimensions.width on
 * the title and the lead), not at markers in the text: headings and
 * paragraphs get the width control, only in the regulation's editor
 * (Regulation::start_editor() sets the flag).
 */
if (
	( window as unknown as { axellRegulationEditor?: boolean } )
		.axellRegulationEditor
) {
	addFilter(
		'blocks.registerBlockType',
		'axell/regulation-width',
		( settings: { supports?: Record< string, unknown > }, name: string ) =>
			'core/heading' === name || 'core/paragraph' === name
				? {
						...settings,
						supports: {
							...settings.supports,
							dimensions: {
								...( settings.supports?.dimensions as object ),
								width: true,
							},
						},
					}
				: settings
	);
}

/*
 * Tracked letters inside a line (the cover's "VERSION 1.0 —", "· CNPJ
 * NO."): a format of the toolbar, saved as <span class="cover__tracked">,
 * styled by regulation.css and pdf.css. Only in the regulation's editor.
 */
if (
	( window as unknown as { axellRegulationEditor?: boolean } )
		.axellRegulationEditor
) {
	registerFormatType( 'axell/tracked', {
		title: _x( 'Tracked', 'regulation format', 'axellcore-atelier' ),
		tagName: 'span',
		className: 'cover__tracked',
		edit: ( {
			isActive,
			value,
			onChange,
		}: {
			isActive: boolean;
			value: Parameters< typeof toggleFormat >[ 0 ];
			onChange: ( next: Parameters< typeof toggleFormat >[ 0 ] ) => void;
		} ) => (
			<RichTextToolbarButton
				icon="editor-expand"
				title={ _x(
					'Tracked',
					'regulation format',
					'axellcore-atelier'
				) }
				isActive={ isActive }
				onClick={ () =>
					onChange( toggleFormat( value, { type: 'axell/tracked' } ) )
				}
			/>
		),
	} as unknown as Parameters< typeof registerFormatType >[ 1 ] );
}

/*
 * The same toggle in the toolbar of the contents' collapse (core/details
 * .toc__details) and of its list (axell/regulation-contents).
 */
if (
	( window as unknown as { axellRegulationEditor?: boolean } )
		.axellRegulationEditor
) {
	addFilter(
		'editor.BlockEdit',
		'axell/regulation-contents-toggle',
		createHigherOrderComponent(
			( BlockEdit ) =>
				function WithContentsToggle( props: {
					name: string;
					isSelected: boolean;
					attributes: { className?: string };
				} ) {
					const isContents =
						'axell/regulation-contents' === props.name ||
						( 'core/details' === props.name &&
							( props.attributes.className ?? '' )
								.split( ' ' )
								.includes( 'toc__details' ) );
					return (
						<>
							<BlockEdit { ...props } />
							{ isContents && props.isSelected && (
								<BlockControls>
									<ContentsToggle />
								</BlockControls>
							) }
						</>
					);
				},
			'withContentsToggle'
		)
	);
}
