import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { ManagedUser } from '@/types';

export default function UserShow({ user }: { user: ManagedUser }) {
    return (
        <>
            <Head title={user.name} />

            <div className="space-y-6 p-4">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <Heading
                        title={user.name}
                        description="Account details and access settings."
                    />
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href="/admin/users">
                                <ArrowLeft />
                                Back
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={`/admin/users/${user.id}/edit`}>
                                <Pencil />
                                Edit user
                            </Link>
                        </Button>
                    </div>
                </div>

                <Card className="max-w-3xl">
                    <CardHeader>
                        <CardTitle>Account details</CardTitle>
                        <CardDescription>
                            Role and account access are enforced by the server.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                            <div>
                                <dt className="text-sm text-muted-foreground">
                                    Full name
                                </dt>
                                <dd className="mt-1 font-medium">
                                    {user.name}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-muted-foreground">
                                    Email address
                                </dt>
                                <dd className="mt-1 font-medium">
                                    {user.email}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-muted-foreground">
                                    Role
                                </dt>
                                <dd className="mt-1">
                                    <Badge variant="outline">
                                        {user.role === 'admin'
                                            ? 'Admin'
                                            : 'Creator'}
                                    </Badge>
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-muted-foreground">
                                    Status
                                </dt>
                                <dd className="mt-1">
                                    <Badge
                                        variant={
                                            user.is_active
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {user.is_active ? 'Active' : 'Inactive'}
                                    </Badge>
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-muted-foreground">
                                    Email verified
                                </dt>
                                <dd className="mt-1 font-medium">
                                    {user.email_verified_at
                                        ? new Date(
                                              user.email_verified_at,
                                          ).toLocaleString()
                                        : 'Not verified'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-muted-foreground">
                                    Created
                                </dt>
                                <dd className="mt-1 font-medium">
                                    {user.created_at
                                        ? new Date(
                                              user.created_at,
                                          ).toLocaleString()
                                        : '—'}
                                </dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

UserShow.layout = {
    breadcrumbs: [
        { title: 'Users', href: '/admin/users' },
        { title: 'Details', href: '/admin/users' },
    ],
};
