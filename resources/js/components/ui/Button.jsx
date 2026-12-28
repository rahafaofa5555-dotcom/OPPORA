import { Link } from 'react-router-dom';

/*
 * Buttons from the design system.
 * variant: 'primary' (filled) | 'secondary' (white with border)
 * size:    'md' (40 px) | 'sm' (32 px)
 * Pass `to` to render a link that looks like a button.
 */
const VARIANTS = {
    primary: 'bg-primary text-white hover:bg-primary-dark',
    secondary: 'border border-line-strong bg-white text-primary hover:bg-primary-light',
};
const SIZES = {
    md: 'h-10 px-4 text-sm',
    sm: 'h-8 px-3 text-sm',
};

export default function Button({ variant = 'primary', size = 'md', to, className = '', disabled, ...props }) {
    const classes =
        'inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-lg font-semibold transition focus-ring ' +
        (disabled ? 'cursor-not-allowed border border-line bg-subtle text-muted ' : VARIANTS[variant] + ' ') +
        SIZES[size] +
        ' ' +
        className;

    if (to && !disabled) return <Link to={to} className={classes} {...props} />;
    return <button className={classes} disabled={disabled} {...props} />;
}
