import { useRef, useState } from 'react';
import Card from '../../components/ui/Card';
import Button from '../../components/ui/Button';
import Alert from '../../components/ui/Alert';
import { api, readError } from '../../api/client';

const MAX_BYTES = 5 * 1024 * 1024; // 5 MB, same limit as the server

function formatDate(iso) {
    return new Date(iso).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

/*
 * FR-03 CV part: upload, view and replace the student's CV.
 * `cv` is { file_name, file_size_kb, uploaded_at } or null.
 * `onChange(cv)` is called with the new CV after a successful upload.
 */
export default function CvCard({ cv, onChange }) {
    const input = useRef(null);
    const [uploading, setUploading] = useState(false);
    const [notice, setNotice] = useState(null); // { type, text }

    // Quick checks in the browser so the student does not wait for a big upload to fail.
    // The server checks the same rules again.
    function problemWith(file) {
        const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
        if (!isPdf) return 'Your CV must be a PDF file.';
        if (file.size > MAX_BYTES) return 'Your CV must be 5 MB or smaller.';
        return null;
    }

    async function upload(e) {
        const file = e.target.files?.[0];
        e.target.value = ''; // choosing the same file again still triggers onChange
        if (!file) return;

        const problem = problemWith(file);
        if (problem) return setNotice({ type: 'error', text: problem });

        const body = new FormData();
        body.append('cv', file);
        setUploading(true);
        setNotice(null);
        try {
            const { data } = await api('post', '/api/student/cv', body);
            onChange(data);
            setNotice({ type: 'success', text: cv ? 'Your CV has been replaced.' : 'Your CV has been uploaded.' });
        } catch (error) {
            const { message, errors } = readError(error);
            setNotice({ type: 'error', text: errors.cv?.[0] ?? message });
        } finally {
            setUploading(false);
        }
    }

    return (
        <Card title="CV">
            {notice && <Alert type={notice.type}>{notice.text}</Alert>}

            {cv ? (
                <div className="flex items-center gap-4 rounded-xl border border-line bg-subtle p-4">
                    <span className="flex h-12 w-10 shrink-0 items-end justify-center rounded border border-line bg-white pb-1 text-[10px] font-bold text-red-700">PDF</span>
                    <div className="min-w-0">
                        <p className="truncate font-semibold text-ink" title={cv.file_name}>{cv.file_name}</p>
                        <p className="text-[13px] text-ink-2">
                            {cv.file_size_kb} KB · uploaded {formatDate(cv.uploaded_at)}
                        </p>
                    </div>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => input.current?.click()}
                    disabled={uploading}
                    className="w-full rounded-xl border border-dashed border-line-strong p-6 text-center text-ink-2 transition hover:border-primary hover:bg-primary-light focus-ring"
                >
                    <span className="block font-semibold text-primary">{uploading ? 'Uploading…' : 'Upload your CV'}</span>
                    <span className="text-[13px]">PDF only, up to 5 MB</span>
                </button>
            )}

            <input ref={input} type="file" accept="application/pdf,.pdf" className="hidden" onChange={upload} aria-label="Choose a CV file" />

            {cv && (
                <div className="mt-4 flex flex-wrap gap-3">
                    {/* The PDF opens in a new tab; only you and companies you apply to can open it. */}
                    <a
                        href="/api/student/cv"
                        target="_blank"
                        rel="noopener"
                        className="inline-flex h-10 items-center justify-center rounded-lg border border-line-strong bg-white px-4 text-sm font-semibold text-primary transition hover:bg-primary-light focus-ring"
                    >
                        View CV
                    </a>
                    <Button variant="secondary" onClick={() => input.current?.click()} disabled={uploading}>
                        {uploading ? 'Uploading…' : 'Replace CV'}
                    </Button>
                </div>
            )}
            <p className="mt-3 text-[13px] text-muted">PDF only, up to 5 MB. Only you and the companies you apply to can see it.</p>
        </Card>
    );
}
