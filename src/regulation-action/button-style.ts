/**
 * The button's colors and border as CSS custom properties (the front end's
 * render.php does the same): the block's color and border supports skip
 * their serialization, so the hover look can use the same properties.
 *
 * WORKAROUND: the hover look is stored as `style[':hover']`, the shape
 * Gutenberg uses for pseudo-states, but Gutenberg only offers the "Pseudo
 * state" menu (and the CSS) to core/button and core/navigation-link. When
 * blocks can opt in (see GUTENBERG-CONTRIBUICOES.md, item 3), migrate: opt
 * the block in, and delete the "Hover" panel (index.tsx), the `--aa-h*`
 * properties here and in render.php, and their rules in the stylesheet. The
 * saved content already has the native shape, so it needs no migration.
 */
type Look = {
	color?: { text?: string; background?: string };
	border?: { color?: string; width?: string; radius?: string };
};

export type Attributes = {
	textColor?: string;
	backgroundColor?: string;
	borderColor?: string;
	style?: Look & { ':hover'?: Look };
};

/**
 * A color value as CSS: a preset reference (`var:preset|color|slug`) or a slug
 * becomes its custom property.
 * @param value
 * @param slug
 */
function color( value?: string, slug?: string ): string | undefined {
	if ( slug ) {
		return `var(--wp--preset--color--${ slug })`;
	}
	if ( value?.startsWith( 'var:preset|color|' ) ) {
		return `var(--wp--preset--color--${ value.split( '|' )[ 2 ] })`;
	}
	return value || undefined;
}

export function buttonStyle(
	attributes: Attributes
): Record< string, string > {
	const { style = {} } = attributes;
	const hover = style[ ':hover' ] ?? {};
	const vars: Record< string, string | undefined > = {
		'--aa-fg': color( style.color?.text, attributes.textColor ),
		'--aa-bg': color( style.color?.background, attributes.backgroundColor ),
		'--aa-bc': color( style.border?.color, attributes.borderColor ),
		'--aa-bw': style.border?.width,
		'--aa-br': style.border?.radius,
		'--aa-hfg': color( hover.color?.text ),
		'--aa-hbg': color( hover.color?.background ),
		'--aa-hbc': color( hover.border?.color ),
	};
	return Object.fromEntries(
		Object.entries( vars ).filter( ( [ , value ] ) => value )
	) as Record< string, string >;
}
