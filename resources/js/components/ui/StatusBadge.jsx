/*
 * Application and opportunity status badges (shared by both themes).
 * The status is always written as text; colour is only a secondary cue.
 */
const STATUS = {
    pending: { label: 'Pending', cls: 'border-amber-400 bg-amber-50 text-amber-700', dot: 'bg-amber-600' },
    under_review: { label: 'Under Review', cls: 'border-violet-400 bg-violet-50 text-violet-700', dot: 'bg-violet-700' },
    accepted: { label: 'Accepted', cls: 'border-green-500 bg-green-50 text-green-700', dot: 'bg-green-700' },
    rejected: { label: 'Rejected', cls: 'border-red-400 bg-red-50 text-red-700', dot: 'bg-red-700' },
    open: { label: 'Open', cls: 'border-green-500 bg-green-50 text-green-700', dot: 'bg-green-700' },
    closed: { label: 'Closed', cls: 'border-slate-400 bg-slate-50 text-ink-2', dot: 'bg-ink-2' },
};

export default function StatusBadge({ status }) {
    const s = STATUS[status] ?? STATUS.closed;
    return (
        <span className={'inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[13px] font-semibold ' + s.cls}>
            <span className={'h-1.5 w-1.5 rounded-full ' + s.dot} />
            {s.label}
        </span>
    );
}
