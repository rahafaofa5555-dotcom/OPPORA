import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { postAuth } from '../auth/requests';
import useAuthForm from '../auth/useAuthForm';
import Button from '../components/ui/Button';
import Card from '../components/ui/Card';
import FormField from '../components/ui/FormField';
import { useTheme } from '../context/ThemeContext';

const roles = [
    ['student', 'Student'],
    ['company', 'Company representative'],
];

export default function Register() {
    const [role, setRole] = useState('student');
    const { setGuestTheme } = useTheme();
    const navigate = useNavigate();
    const { handleSubmit, pending, errors, message } = useAuthForm(async (fields) => {
        await postAuth('/register', fields, 201);
        navigate('/login', { replace: true, state: { registered: true } });
    });

    useEffect(() => {
        setGuestTheme(role);
        return () => setGuestTheme('student');
    }, [role, setGuestTheme]);

    return (
        <div className="mx-auto max-w-md">
            <Card title="Create account">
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

                        <FormField label="Full name" name="full_name" autoComplete="name" maxLength={255} required error={errors.full_name?.[0]} />
                        {role === 'company' && (
                            <FormField label="Company name" name="company_name" autoComplete="organization" maxLength={255} required error={errors.company_name?.[0]} />
                        )}
                        <FormField id="register-email" label="Email" name="email" type="email" autoComplete="email" maxLength={255} required error={errors.email?.[0]} />
                        <FormField id="register-password" label="Password" name="password" type="password" autoComplete="new-password" required error={errors.password?.[0]} />
                        <Button type="submit" className="w-full" disabled={pending}>
                            {pending ? 'Creating account…' : 'Create account'}
                        </Button>
                    </fieldset>
                </form>
                <p className="mt-5 hidden text-center text-ink-2 xl:block">
                    Already have an account? <Link className="font-semibold text-primary underline underline-offset-4" to="/login">Log in</Link>
                </p>
            </Card>
        </div>
    );
}
