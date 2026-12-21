import { Head, Link, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import {
    search as searchProducts,
    show as showProduct,
} from '@/routes/products';
import type { PlatformSettings } from '@/types';

interface Product {
    id: number;
    title: string;
    slug: string;
    price: number;
    sale_price: number | null;
    images: string[];
    brand: string;
    order_type?: string;
}

interface ProductResults {
    data: Product[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

interface Props {
    searchTerm: string;
    products: ProductResults | null;
}

export default function SearchPage({ searchTerm, products }: Props) {
    const [query, setQuery] = useState(searchTerm);
    const { settings } = usePage<{ settings?: PlatformSettings }>().props;
    const currencyIcon = settings?.general?.currency_icon || 'Rs.';

    const submitSearch = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(searchProducts.url(), { q: query.trim() });
    };

    return (
        <>
            <Head title={searchTerm ? `Search: ${searchTerm}` : 'Search'} />
            <main className="mx-auto min-h-[60vh] max-w-7xl px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
                <header className="mx-auto max-w-3xl text-center">
                    <p className="text-xs font-semibold tracking-[0.2em] text-neutral-500 uppercase">
                        Store catalogue
                    </p>
                    <h1 className="mt-3 font-serif text-3xl text-neutral-900 sm:text-4xl">
                        Search designs
                    </h1>
                    <form
                        onSubmit={submitSearch}
                        className="mt-7 flex items-center gap-2 border-b border-neutral-300 pb-2 text-left focus-within:border-neutral-900"
                    >
                        <Search
                            className="size-5 shrink-0 text-neutral-500"
                            aria-hidden="true"
                        />
                        <input
                            type="search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            maxLength={120}
                            placeholder="Search by design name, SKU, or collection"
                            aria-label="Search products"
                            className="min-w-0 flex-1 bg-transparent py-2 text-sm text-neutral-900 outline-none placeholder:text-neutral-400 sm:text-base"
                        />
                        <button
                            type="submit"
                            className="bg-neutral-900 px-4 py-2 text-xs font-semibold tracking-wider text-white uppercase transition-colors hover:bg-neutral-700"
                        >
                            Search
                        </button>
                    </form>
                </header>

                {searchTerm ? (
                    <section className="mt-10 sm:mt-14">
                        <div className="mb-5 flex flex-wrap items-baseline justify-between gap-2 border-b border-neutral-200 pb-3">
                            <h2 className="text-sm font-medium text-neutral-900 sm:text-base">
                                Results for “{searchTerm}”
                            </h2>
                            {products && (
                                <span className="text-xs text-neutral-500">
                                    {products.total}{' '}
                                    {products.total === 1
                                        ? 'design'
                                        : 'designs'}
                                </span>
                            )}
                        </div>

                        {products && products.data.length > 0 ? (
                            <>
                                <div className="grid grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-3 sm:gap-x-6 lg:grid-cols-4">
                                    {products.data.map((product) => (
                                        <Link
                                            key={product.id}
                                            href={showProduct.url(product.slug)}
                                            className="group min-w-0"
                                        >
                                            <div className="aspect-3/4 overflow-hidden bg-neutral-100">
                                                {product.images[0] ? (
                                                    <img
                                                        src={product.images[0]}
                                                        alt={product.title}
                                                        className="h-full w-full object-cover object-top transition-transform duration-500 group-hover:scale-105"
                                                    />
                                                ) : (
                                                    <div className="flex h-full items-center justify-center text-xs tracking-wider text-neutral-400 uppercase">
                                                        Image unavailable
                                                    </div>
                                                )}
                                            </div>
                                            <div className="mt-3 space-y-1">
                                                <h3 className="line-clamp-2 text-sm leading-snug font-medium text-neutral-900">
                                                    {product.title}
                                                </h3>
                                                <p className="text-xs text-neutral-500">
                                                    {product.brand}
                                                </p>
                                                <p className="text-sm font-semibold text-neutral-900">
                                                    {product.order_type ===
                                                    'whatsapp'
                                                        ? 'Price on WhatsApp'
                                                        : `${currencyIcon}${(product.sale_price ?? product.price).toLocaleString('en-PK')}`}
                                                </p>
                                            </div>
                                        </Link>
                                    ))}
                                </div>

                                {products.last_page > 1 && (
                                    <nav
                                        aria-label="Search result pages"
                                        className="mt-10 flex items-center justify-center gap-6"
                                    >
                                        {products.prev_page_url ? (
                                            <Link
                                                href={products.prev_page_url}
                                                className="text-sm text-neutral-700 underline underline-offset-4 hover:text-neutral-950"
                                            >
                                                Previous
                                            </Link>
                                        ) : (
                                            <span className="text-sm text-neutral-300">
                                                Previous
                                            </span>
                                        )}
                                        <span className="text-xs text-neutral-500">
                                            Page {products.current_page} of{' '}
                                            {products.last_page}
                                        </span>
                                        {products.next_page_url ? (
                                            <Link
                                                href={products.next_page_url}
                                                className="text-sm text-neutral-700 underline underline-offset-4 hover:text-neutral-950"
                                            >
                                                Next
                                            </Link>
                                        ) : (
                                            <span className="text-sm text-neutral-300">
                                                Next
                                            </span>
                                        )}
                                    </nav>
                                )}
                            </>
                        ) : (
                            <div className="py-16 text-center">
                                <p className="font-serif text-xl text-neutral-800">
                                    No designs found
                                </p>
                                <p className="mt-2 text-sm text-neutral-500">
                                    Try another name, SKU, or collection.
                                </p>
                            </div>
                        )}
                    </section>
                ) : (
                    <p className="mt-10 text-center text-sm text-neutral-500">
                        Enter a design name, SKU, or collection to start
                        searching.
                    </p>
                )}
            </main>
        </>
    );
}
