import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import type { User } from '@/types';

export function UserInfo({
    user,
    showIdentifier = false,
}: {
    user: User;
    showIdentifier?: boolean;
}) {
    const getInitials = useInitials();

    return (
        <>
            <Avatar className="h-8 w-8 overflow-hidden rounded-full">
                <AvatarFallback className="rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                    {getInitials(user.nama_lengkap)}
                </AvatarFallback>
            </Avatar>
            <div className="grid min-w-0 flex-1 text-left text-sm leading-tight">
                <span className="truncate font-medium">
                    {user.nama_lengkap}
                </span>
                {showIdentifier && (
                    <span className="truncate text-xs text-muted-foreground tabular-nums">
                        {user.nim_nip}
                    </span>
                )}
            </div>
        </>
    );
}
