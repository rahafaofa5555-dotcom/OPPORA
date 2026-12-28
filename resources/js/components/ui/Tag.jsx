// Tag: 'primary' (theme light) for type, 'neutral' (grey) for field, skills, etc.
export default function Tag({ variant = 'neutral', children }) {
    const cls =
        variant === 'primary'
            ? 'bg-primary-light text-primary'
            : 'border border-line bg-subtle text-ink-2';
    return <span className={'user-text inline-flex max-w-full items-center rounded-md px-3 py-1 text-[13px] font-medium ' + cls}>{children}</span>;
}
