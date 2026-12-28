// Page title (H1 · 24 bold) with an optional subtitle and buttons on the right.
export default function PageHeader({ title, subtitle, actions }) {
    return (
        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0">
                <h1 className="user-text text-2xl font-bold text-ink">{title}</h1>
                {subtitle && <p className="mt-1 text-sm text-ink-2">{subtitle}</p>}
            </div>
            {actions && <div className="flex shrink-0 flex-wrap gap-2">{actions}</div>}
        </div>
    );
}
