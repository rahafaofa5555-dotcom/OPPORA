// The OPPORA logo: a rounded square with "O" in the theme colour, then the name.
export default function Logo({ inverted = false }) {
    return (
        <span className="flex items-center gap-3">
            <span
                className={
                    'flex h-9 w-9 items-center justify-center rounded-lg text-base font-bold ' +
                    (inverted ? 'bg-white text-primary-dark' : 'bg-primary text-white')
                }
            >
                O
            </span>
            <span className={'text-xl font-bold tracking-wide ' + (inverted ? 'text-white' : 'text-ink')}>OPPORA</span>
        </span>
    );
}
