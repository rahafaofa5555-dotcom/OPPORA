// Card: radius 12, padding 24, 1 px border, small shadow.
export default function Card({ title, actions, children, className = '' }) {
    return (
        <section className={'min-w-0 rounded-xl border border-line bg-white p-6 shadow-card ' + className}>
            {(title || actions) && (
                <div className="mb-4 flex items-center justify-between gap-4">
                    {title && <h2 className="user-text min-w-0 text-lg font-semibold text-ink">{title}</h2>}
                    {actions}
                </div>
            )}
            {children}
        </section>
    );
}
