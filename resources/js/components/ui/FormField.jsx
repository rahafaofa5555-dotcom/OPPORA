/*
 * Label + input + error message, styled like the design system.
 * Use `as="select"` or `as="textarea"` for other controls.
 *   <FormField label="Email" type="email" value={email} onChange={...} error={errors.email} />
 */
export default function FormField({ label, error, as = 'input', id, className = '', children, ...props }) {
    const Control = as;
    const fieldId = id ?? props.name;
    const errorId = error && fieldId ? fieldId + '-error' : undefined;
    const control =
        'w-full rounded-lg border bg-white px-4 text-sm text-ink placeholder:text-muted focus-ring ' +
        (as === 'textarea' ? 'min-h-24 py-3 ' : 'h-10 ') +
        (error ? 'border-red-600' : 'border-line-strong');

    return (
        <div className={className}>
            {label && (
                <label htmlFor={fieldId} className="mb-1.5 block text-[13px] font-semibold text-ink">
                    {label}
                </label>
            )}
            <Control id={fieldId} className={control} aria-invalid={!!error} aria-describedby={errorId} {...props}>
                {children}
            </Control>
            {error && <p id={errorId} className="mt-1.5 text-[13px] text-red-700">{error}</p>}
        </div>
    );
}
