/*
 * Label + input + error message, styled like the design system.
 * Use `as="select"` or `as="textarea"` for other controls.
 *   <FormField label="Email" type="email" value={email} onChange={...} error={errors.email} />
 * Pass `counter` with `maxLength` and a controlled `value` to show "used / limit" under the field.
 */
export default function FormField({ label, error, as = 'input', id, className = '', counter = false, children, ...props }) {
    const Control = as;
    const fieldId = id ?? props.name;
    const errorId = error && fieldId ? fieldId + '-error' : undefined;
    const showCounter = counter && props.maxLength && typeof props.value === 'string';
    const counterId = showCounter && fieldId ? fieldId + '-count' : undefined;
    const describedBy = [errorId, counterId].filter(Boolean).join(' ') || undefined;
    const used = showCounter ? props.value.length : 0;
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
            <Control id={fieldId} className={control} aria-invalid={!!error} aria-describedby={describedBy} {...props}>
                {children}
            </Control>
            {(error || showCounter) && (
                <div className="mt-1.5 flex items-start gap-3 text-[13px]">
                    {error && <p id={errorId} className="min-w-0 flex-1 text-red-700">{error}</p>}
                    {showCounter && (
                        <p id={counterId} className={'ml-auto shrink-0 tabular-nums ' + (used >= props.maxLength ? 'font-semibold text-ink-2' : 'text-muted')}>
                            {used.toLocaleString()} / {props.maxLength.toLocaleString()}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
