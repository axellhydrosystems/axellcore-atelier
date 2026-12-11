/**
 * axell/atelier-logo: the Atelier Axell logo, as core's Site Logo. A dynamic
 * block (render.php); the editor previews it as rendered.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import * as blockEditor from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
	ToolbarButton,
	ToolbarGroup,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import metadata from './block.json';
import './style.scss';

const { BlockControls, InspectorControls, MediaReplaceFlow, useBlockProps } =
	blockEditor as unknown as {
		BlockControls: React.ComponentType< Record< string, unknown > >;
		InspectorControls: React.ComponentType< Record< string, unknown > >;
		MediaReplaceFlow: React.ComponentType< Record< string, unknown > >;
		useBlockProps: (
			props?: Record< string, unknown >
		) => Record< string, unknown >;
	};

type Attributes = {
	mediaId: number;
	width: number;
	isLink: boolean;
	linkTarget: '_self' | '_blank';
};

function Edit( {
	attributes,
	setAttributes,
}: {
	attributes: Attributes;
	setAttributes: ( next: Partial< Attributes > ) => void;
} ) {
	const { mediaId, width, isLink, linkTarget } = attributes;
	return (
		<>
			<BlockControls group="block">
				<ToolbarGroup>
					<MediaReplaceFlow
						mediaId={ mediaId }
						allowedTypes={ [ 'image' ] }
						accept="image/*"
						onSelect={ ( media: { id: number } ) =>
							setAttributes( { mediaId: media.id } )
						}
						name={ __( 'Replace logo', 'axellcore-atelier' ) }
					/>
					{ mediaId ? (
						<ToolbarButton
							onClick={ () => setAttributes( { mediaId: 0 } ) }
						>
							{ __(
								'Use the Atelier logo',
								'axellcore-atelier'
							) }
						</ToolbarButton>
					) : null }
				</ToolbarGroup>
			</BlockControls>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'axellcore-atelier' ) }>
					<RangeControl
						label={ __( 'Image width', 'axellcore-atelier' ) }
						value={ width }
						min={ 20 }
						max={ 400 }
						onChange={ ( value?: number ) =>
							setAttributes( { width: value ?? 68 } )
						}
					/>
					<ToggleControl
						label={ __(
							'Link to the Atelier page',
							'axellcore-atelier'
						) }
						checked={ isLink }
						onChange={ ( value ) =>
							setAttributes( { isLink: value } )
						}
					/>
					{ isLink && (
						<SelectControl
							label={ __( 'Open the link', 'axellcore-atelier' ) }
							value={ linkTarget }
							options={ [
								{
									value: '_self',
									label: __(
										'In the same tab',
										'axellcore-atelier'
									),
								},
								{
									value: '_blank',
									label: __(
										'In a new tab',
										'axellcore-atelier'
									),
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { linkTarget: value } )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>
			<div
				{ ...useBlockProps( { className: 'aa-atelier-logo-preview' } ) }
			>
				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
				/>
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} as unknown as Parameters< typeof registerBlockType >[ 1 ] );
