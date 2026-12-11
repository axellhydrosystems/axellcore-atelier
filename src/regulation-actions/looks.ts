/**
 * The three looks of the regulation's buttons, written explicitly into each
 * button block (the header part and the dialog's markup carry the same
 * values; the stylesheet picks no color). The hover look is `style[':hover']`
 * (a workaround, see src/regulation-action/button-style.ts).
 */
export const SECONDARY = {
	style: {
		color: { text: '#7f6339' },
		border: { color: '#7f6339' },
		':hover': {
			color: { text: '#ffffff', background: '#7f6339' },
			border: { color: '#7f6339' },
		},
	},
};

export const PRIMARY = {
	style: {
		color: { background: '#7f6339', text: '#ffffff' },
		border: { color: '#7f6339' },
		':hover': {
			color: { text: '#ffffff', background: '#634d2c' },
			border: { color: '#634d2c' },
		},
	},
};

export const TERTIARY = {
	style: {
		color: { text: '#7f6339' },
		border: { color: 'transparent' },
		':hover': {
			color: { text: '#634d2c', background: 'transparent' },
			border: { color: 'transparent' },
		},
	},
};
