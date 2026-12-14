import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Eye,
    Pencil,
    Search,
    Trash2,
    UserCheck,
    UserPlus,
    UserX,
    X,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { ManagedUser, Paginated, UserRole } from '@/types';

type Props = {
    users: Paginated<ManagedUser>;
    filters: {
        search: string;
        role: UserRole | '';
        status: 'active' | 'inactive' | '';
    };
    roles: UserRole[];
};

function paginationLabel(label: string): string {
    return label.replace('&laquo;', '«').replace('&raquo;', '»');
}

export default function UsersIndex({ users, filters, roles }: Props) {
    const page = usePage<{ errors: Record<string, string> }>();
    const [search, setSearch] = useState(filters.search);
    const [role, setRole] = useState<Props['filters']['role']>(filters.role);
    const [status, setStatus] = useState<Props['filters']['status']>(
        filters.status,
    );
    const [userToDelete, setUserToDelete] = useState<ManagedUser | null>(null);
    const errors = Object.values(page.props.errors ?? {});

    const submitFilters = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/admin/users',
            { search, role, status },
            { preserveState: true, replace: true },
        );
    };

    const clearFilters = () => {
        setSearch('');
        setRole('');
        setStatus('');
        router.get('/admin/users', {}, { preserveState: true, replace: true });
    };

    const toggleStatus = (user: ManagedUser) => {
        router.patch(
            `/admin/users/${user.id}/status`,
            { is_active: !user.is_active },
            { preserveScroll: true },
        );
    };

    const deleteUser = () => {
        if (!userToDelete) return;

        router.delete(`/admin/users/${userToDelete.id}`, {
            preserveScroll: true,
            onFinish: () => setUserToDelete(null),
        });
    };

    return (
        <>
            <Head title="User management" />

            <div className="space-y-6 p-4">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <Heading
                        title="Users"
                        description="Manage access, roles, and account status."
                    />
                    <Button asChild>
                        <Link href="/admin/users/create">
                            <UserPlus />
                            Add user
                        </Link>
                    </Button>
                </div>

                {errors.length > 0 && (
                    <AlertError errors={errors} title="Action not completed" />
                )}

                <Card>
                    <CardContent className="space-y-4 pt-6">
                        <form
                            onSubmit={submitFilters}
                            className="grid gap-3 md:grid-cols-[minmax(0,1fr)_12rem_12rem_auto_auto]"
                        >
                            <Input
                                aria-label="Search users"
                                placeholder="Search by name or email"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                            <select
                                aria-label="Filter by role"
                                value={role}
                                onChange={(event) =>
                                    setRole(
                                        event.target
                                            .value as Props['filters']['role'],
                                    )
                                }
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">All roles</option>
                                {roles.map((roleName) => (
                                    <option key={roleName} value={roleName}>
                                        {roleName === 'admin'
                                            ? 'Admin'
                                            : 'Creator'}
                                    </option>
                                ))}
                            </select>
                            <select
                                aria-label="Filter by status"
                                value={status}
                                onChange={(event) =>
                                    setStatus(
                                        event.target
                                            .value as Props['filters']['status'],
                                    )
                                }
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <Button type="submit">
                                <Search />
                                Search
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={clearFilters}
                                disabled={!search && !role && !status}
                            >
                                <X />
                                Clear
                            </Button>
                        </form>

                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            User
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Role
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Status
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {users.data.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="px-4 py-12 text-center text-muted-foreground"
                                            >
                                                No users found.
                                            </td>
                                        </tr>
                                    ) : (
                                        users.data.map((user) => (
                                            <tr key={user.id}>
                                                <td className="px-4 py-3">
                                                    <div className="font-medium">
                                                        {user.name}
                                                        {user.is_current_user && (
                                                            <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                                (you)
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="text-muted-foreground">
                                                        {user.email}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge variant="outline">
                                                        {user.role === 'admin'
                                                            ? 'Admin'
                                                            : 'Creator'}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge
                                                        variant={
                                                            user.is_active
                                                                ? 'default'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {user.is_active
                                                            ? 'Active'
                                                            : 'Inactive'}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            asChild
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`View ${user.name}`}
                                                        >
                                                            <Link
                                                                href={`/admin/users/${user.id}`}
                                                            >
                                                                <Eye />
                                                            </Link>
                                                        </Button>
                                                        <Button
                                                            asChild
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Edit ${user.name}`}
                                                        >
                                                            <Link
                                                                href={`/admin/users/${user.id}/edit`}
                                                            >
                                                                <Pencil />
                                                            </Link>
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            disabled={
                                                                !user.can_change_status
                                                            }
                                                            onClick={() =>
                                                                toggleStatus(
                                                                    user,
                                                                )
                                                            }
                                                            aria-label={
                                                                user.is_active
                                                                    ? `Deactivate ${user.name}`
                                                                    : `Activate ${user.name}`
                                                            }
                                                        >
                                                            {user.is_active ? (
                                                                <UserX />
                                                            ) : (
                                                                <UserCheck />
                                                            )}
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            disabled={
                                                                !user.can_delete
                                                            }
                                                            onClick={() =>
                                                                setUserToDelete(
                                                                    user,
                                                                )
                                                            }
                                                            aria-label={`Delete ${user.name}`}
                                                        >
                                                            <Trash2 className="text-destructive" />
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-muted-foreground">
                                {users.total === 0
                                    ? '0 users'
                                    : `${users.from}-${users.to} of ${users.total} users`}
                            </p>
                            <div className="flex flex-wrap gap-1">
                                {users.links.map((link, index) => (
                                    <Button
                                        key={`${link.label}-${index}`}
                                        asChild={link.url !== null}
                                        variant={
                                            link.active ? 'default' : 'outline'
                                        }
                                        size="sm"
                                        disabled={link.url === null}
                                    >
                                        {link.url === null ? (
                                            <span>
                                                {paginationLabel(link.label)}
                                            </span>
                                        ) : (
                                            <Link href={link.url} preserveState>
                                                {paginationLabel(link.label)}
                                            </Link>
                                        )}
                                    </Button>
                                ))}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Dialog
                open={userToDelete !== null}
                onOpenChange={(open) => !open && setUserToDelete(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete user?</DialogTitle>
                        <DialogDescription>
                            {userToDelete?.name} will be permanently deleted
                            with all associated data. This action cannot be
                            undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setUserToDelete(null)}
                        >
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={deleteUser}>
                            <Trash2 />
                            Delete user
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [{ title: 'Users', href: '/admin/users' }],
};
