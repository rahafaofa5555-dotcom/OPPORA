// Success or error notice shown above a form.
export default function Alert({ type = 'success', children }) {
    const cls =
        type === 'success'
            ? 'border-green-300 bg-green-50 text-green-800'
            : 'border-red-300 bg-red-50 text-red-800';
    return (
        <div role={type === 'success' ? 'status' : 'alert'} className={'mb-6 flex items-center gap-2 rounded-xl border px-5 py-3 ' + cls}>
            {type === 'success' && <span aria-hidden="true">✓</span>}
            {children}
        </div>
    );
}
