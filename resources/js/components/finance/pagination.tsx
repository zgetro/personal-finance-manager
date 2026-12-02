import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export function Pagination({ links }: { links: PaginationLink[] }) {
    if (links.length <= 3) {
        return null;
    }

    return (
        <nav
            className="flex flex-wrap items-center justify-center gap-1"
            aria-label="Pagination"
        >
            {links.map((link, index) => {
                const isPrevious = index === 0;
                const isNext = index === links.length - 1;
                const label = link.label
                    .replace('&laquo;', '')
                    .replace('&raquo;', '')
                    .trim();

                return (
                    <Button
                        key={`${link.label}-${index}`}
                        asChild={link.url !== null}
                        variant={link.active ? 'default' : 'outline'}
                        size="sm"
                        disabled={link.url === null}
                        className="min-w-9"
                    >
                        {link.url ? (
                            <Link href={link.url} preserveScroll>
                                {isPrevious ? (
                                    <ChevronLeft className="size-4" />
                                ) : isNext ? (
                                    <ChevronRight className="size-4" />
                                ) : (
                                    label
                                )}
                            </Link>
                        ) : (
                            <span>
                                {isPrevious ? (
                                    <ChevronLeft className="size-4" />
                                ) : isNext ? (
                                    <ChevronRight className="size-4" />
                                ) : (
                                    label
                                )}
                            </span>
                        )}
                    </Button>
                );
            })}
        </nav>
    );
}
