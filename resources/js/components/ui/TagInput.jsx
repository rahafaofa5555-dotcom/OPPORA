import { useState } from 'react';

/*
 * A list of tags you can add to and remove from (skills, interests).
 * Type and press Enter or comma to add; click × to remove. `maxLength` limits each new tag.
 *   <TagInput label="Skills" value={skills} onChange={setSkills} placeholder="+ Add skill" />
 */
export default function TagInput({ label, id, value, onChange, placeholder = '+ Add', variant = 'primary', error, max = 30, maxLength = 50 }) {
    const [draft, setDraft] = useState('');
    const tagClass = variant === 'primary' ? 'bg-primary-light text-primary' : 'border border-line bg-subtle text-ink-2';

    function add() {
        const name = draft.trim();
        setDraft('');
        if (!name || value.length >= max) return;
        if (value.some((v) => v.toLowerCase() === name.toLowerCase())) return;
        onChange([...value, name]);
    }

    function handleKeyDown(e) {
        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            add();
        } else if (e.key === 'Backspace' && draft === '' && value.length) {
            onChange(value.slice(0, -1));
        }
    }

    return (
        <div>
            {label && (
                <label htmlFor={id} className="mb-1.5 block text-[13px] font-semibold text-ink">
                    {label}
                </label>
            )}
            <div
                className={
                    'flex min-h-12 flex-wrap items-center gap-2 rounded-lg border bg-white px-2 py-2 focus-within:border-primary focus-within:shadow-[0_0_0_3px_var(--primary-light)] ' +
                    (error ? 'border-red-600' : 'border-line-strong')
                }
            >
                {value.map((tag) => (
                    <span key={tag} className={'inline-flex items-center gap-1 rounded-md py-1 pl-3 pr-1.5 text-[13px] font-medium ' + tagClass}>
                        {tag}
                        <button
                            type="button"
                            onClick={() => onChange(value.filter((t) => t !== tag))}
                            className="rounded px-1 leading-none opacity-60 hover:opacity-100"
                            aria-label={`Remove ${tag}`}
                        >
                            ×
                        </button>
                    </span>
                ))}
                <input
                    id={id}
                    value={draft}
                    onChange={(e) => setDraft(e.target.value)}
                    onKeyDown={handleKeyDown}
                    onBlur={add}
                    maxLength={maxLength}
                    placeholder={value.length >= max ? `Maximum ${max}` : placeholder}
                    disabled={value.length >= max}
                    className="min-w-32 flex-1 border-0 bg-transparent px-1 text-sm outline-none placeholder:text-muted"
                />
            </div>
            {error && <p className="mt-1.5 text-[13px] text-red-700">{error}</p>}
        </div>
    );
}
