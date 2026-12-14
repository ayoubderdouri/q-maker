import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Save, ShieldAlert } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ManagedUser, UserRole } from '@/types';

type Props = {
    user?: ManagedUser;
    roles: UserRole[];
};

export default function UserForm({ user, roles }: Props) {
    const isEditing = user !== undefined;
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        password_confirmation: '',
        role: (user?.role ?? 'creator') as UserRole,
        is_active: user?.is_active ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (isEditing) {
            form.put(`/admin/users/${user.id}`, { preserveScroll: true });
            return;
        }

        form.post('/admin/users', { preserveScroll: true });
    };

    return (
        <>
            <Head title={isEditing ? `Edit ${user.name}` : 'Add user'} />

            <div className="space-y-6 p-4">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <Heading
                        title={isEditing ? 'Edit user' : 'Add user'}
                        description={
                            isEditing
                                ? 'Update account details, role, and access.'
                                : 'Create an account and assign its permissions.'
                        }
                    />
                    <Button asChild variant="outline">
                        <Link href="/admin/users">
                            <ArrowLeft />
                            Back to users
                        </Link>
                    </Button>
                </div>

                <Card className="max-w-3xl">
                    <CardContent className="pt-6">
                        <form onSubmit={submit} className="space-y-6">
                            {isEditing &&
                                (!user.can_change_role ||
                                    !user.can_change_status) && (
                                    <Alert>
                                        <ShieldAlert />
                                        <AlertTitle>
                                            Administrator safeguards
                                        </AlertTitle>
                                        <AlertDescription>
                                            Critical role and status changes are
                                            disabled for this account.
                                        </AlertDescription>
                                    </Alert>
                                )}

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Full name</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        value={form.data.name}
                                        onChange={(event) =>
                                            form.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="name"
                                        required
                                    />
                                    <InputError message={form.errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="email">Email address</Label>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        value={form.data.email}
                                        onChange={(event) =>
                                            form.setData(
                                                'email',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="email"
                                        required
                                    />
                                    <InputError message={form.errors.email} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        Password
                                        {isEditing && (
                                            <span className="font-normal text-muted-foreground">
                                                {' '}
                                                (leave blank to keep current)
                                            </span>
                                        )}
                                    </Label>
                                    <Input
                                        id="password"
                                        name="password"
                                        type="password"
                                        value={form.data.password}
                                        onChange={(event) =>
                                            form.setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="new-password"
                                        required={!isEditing}
                                    />
                                    <InputError
                                        message={form.errors.password}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
                                        Confirm password
                                    </Label>
                                    <Input
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        type="password"
                                        value={form.data.password_confirmation}
                                        onChange={(event) =>
                                            form.setData(
                                                'password_confirmation',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="new-password"
                                        required={!isEditing}
                                    />
                                    <InputError
                                        message={
                                            form.errors.password_confirmation
                                        }
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="role">Role</Label>
                                    <select
                                        id="role"
                                        name="role"
                                        value={form.data.role}
                                        onChange={(event) =>
                                            form.setData(
                                                'role',
                                                event.target.value as UserRole,
                                            )
                                        }
                                        disabled={
                                            isEditing && !user.can_change_role
                                        }
                                        className="h-9 rounded-md border border-input bg-background px-3 text-sm disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {roles.map((role) => (
                                            <option key={role} value={role}>
                                                {role === 'admin'
                                                    ? 'Admin'
                                                    : 'Creator'}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.role} />
                                </div>

                                <div className="grid gap-2">
                                    <Label>Account status</Label>
                                    <label className="flex h-9 items-center gap-3 rounded-md border border-input px-3 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={form.data.is_active}
                                            onChange={(event) =>
                                                form.setData(
                                                    'is_active',
                                                    event.target.checked,
                                                )
                                            }
                                            disabled={
                                                isEditing &&
                                                !user.can_change_status
                                            }
                                        />
                                        Active account
                                    </label>
                                    <InputError
                                        message={form.errors.is_active}
                                    />
                                </div>
                            </div>

                            <div className="flex justify-end gap-2">
                                <Button asChild variant="outline">
                                    <Link href="/admin/users">Cancel</Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    <Save />
                                    {isEditing ? 'Save changes' : 'Create user'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

UserForm.layout = {
    breadcrumbs: [
        { title: 'Users', href: '/admin/users' },
        { title: 'User', href: '/admin/users' },
    ],
};
