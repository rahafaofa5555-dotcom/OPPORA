import { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { postAuth, readGooglePending } from '../auth/requests';
import useAuthForm from '../auth/useAuthForm';
import Button from '../components/ui/Button';
import Card from '../components/ui/Card';
import FormField from '../components/ui/FormField';
import GoogleButton from '../components/GoogleButton';
import Recaptcha from '../components/Recaptcha';
import { useTheme } from '../context/ThemeContext';

const roles = [
    ['student', 'Student'],
    ['company', 'Company representative'],
];

export default function Register() {
    const { search } = useLocation();
    // "/register?role=company" (the login page's "Hiring?" link) starts on Company.
    const [role, setRole] = useState(() => (new URLSearchParams(search).get('role') === 'company' ? 'company' : 'student'));
    const { setGuestTheme } = useTheme();
    const navigate = useNavigate();
    const fromGoogle = new URLSearchParams(search).get('google') === '1';
    // undefined while loading, null when there is no pending Google sign-up.
    const [google, setGoogle] = useState(fromGoogle ? undefined : null);
    const { handleSubmit, pending, errors, message, attempt } = useAuthForm(async (fields) => {
        if (google) {
            // Signed in straight away; a full load picks up the new session everywhere.
            const { redirect_to } = await postAuth('/register/google', fields, 201);
            window.location.assign(redirect_to);
            return;
        }
        await postAuth('/register', fields, 201);
        navigate('/login', { replace: true, state: { registered: true } });
    });

    useEffect(() => {
        if (!fromGoogle) return undefined;
        let active = true;
        readGooglePending().then((data) => active && setGoogle(data));
        return () => {
            active = false;
        };
    }, [fromGoogle]);

    useEffect(() => {
        setGuestTheme(role);
        return () => setGuestTheme('student');
    }, [role, setGuestTheme]);

    return (
        <div className="mx-auto max-w-md">
            <Card title="Create account">
                {google && (
                    <p role="status" className="mb-4 rounded-lg bg-primary-light px-4 py-3 text-primary">
                        Google confirmed {google.email}. Choose your account type to finish.
                    </p>
                )}
                {message && <p role="alert" className="mb-4 text-red-700">{message}</p>}
                <form onSubmit={handleSubmit} noValidate aria-busy={pending}>
                    <fieldset disabled={pending} className="min-w-0 space-y-4">
                        <fieldset aria-describedby={errors.role ? 'role-error' : undefined}>
                            <legend className="mb-1.5 text-[13px] font-semibold">I am a</legend>
                            <div className="grid grid-cols-2 gap-1 rounded-lg bg-subtle p-1">
                                {roles.map(([value, label]) => (
                                    <label key={value} className="relative">
                                        <input
                                            className="peer sr-only"
                                            type="radio"
                                            name="role"
                                            value={value}
                                            checked={role === value}
                                            onChange={() => setRole(value)}
                                            required
                                        />
                                        <span className="flex min-h-10 items-center justify-center rounded-md px-2 py-1 text-center text-sm font-semibold text-ink-2 peer-checked:bg-white peer-checked:text-primary peer-checked:shadow-card peer-focus-visible:outline-2 peer-focus-visible:outline-primary">
                                            {label}
                                        </span>
                                    </label>
                                ))}
                            </div>
                            {errors.role && <p id="role-error" className="mt-1.5 text-[13px] text-red-700">{errors.role[0]}</p>}
                        </fieldset>

                        <FormField key={google?.email ?? 'manual'} label="Full name" name="full_name" autoComplete="name" maxLength={255} required defaultValue={google?.full_name ?? ''} error={errors.full_name?.[0]} />
                        {role === 'company' && (
                            <FormField label="Company name" name="company_name" autoComplete="organization" maxLength={255} required error={errors.company_name?.[0]} />
                        )}
                        {!google && (
                            <>
                                <FormField id="register-email" label="Email" name="email" type="email" autoComplete="email" maxLength={255} required error={errors.email?.[0]} />
                                <FormField id="register-password" label="Password" name="password" type="password" autoComplete="new-password" required error={errors.password?.[0]} />
                                <Recaptcha key={attempt} error={errors['g-recaptcha-response']?.[0]} />
                            </>
                        )}
                        <Button type="submit" className="w-full" disabled={pending || google === undefined}>
                            {pending ? 'Creating account…' : 'Create account'}
                        </Button>
                    </fieldset>
                </form>
                {!google && <GoogleButton />}
                <p className="mt-5 text-center text-ink-2">
                    Already have an account? <Link className="font-semibold text-primary underline underline-offset-4" to="/login">Log in</Link>
                </p>
            </Card>
        </div>
    );
}
