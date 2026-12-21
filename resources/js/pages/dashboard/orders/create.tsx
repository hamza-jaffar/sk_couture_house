import {
    searchProducts,
    store,
} from '@/actions/Modules/Order/Http/Controllers/OrderController';
import Heading from '@/components/heading';
import InputError from '@/components/ui/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';

type OrderItemForm = {
    product_id: number | null;
    product_title: string;
    quantity: string;
    unit_price: string;
};

type SearchableProduct = {
    id: number;
    title: string;
    sku: string | null;
    unit_price: number | null;
};

type OrderFormData = {
    customer_name: string;
    customer_email: string;
    customer_phone: string;
    shipping_address: {
        line1: string;
        city: string;
        region: string;
        postal_code: string;
        country: string;
    };
    notes: string;
    items: OrderItemForm[];
    amount_upfront: string;
};

type Props = {
    currencyIcon: string;
    upfrontPercentage: number;
};

export default function OrderCreate({
    currencyIcon,
    upfrontPercentage,
}: Props) {
    const [itemKeys, setItemKeys] = useState(['order-item-0']);
    const [nextItemKey, setNextItemKey] = useState(1);
    const [hasCustomUpfront, setHasCustomUpfront] = useState(false);
    const [selectedProducts, setSelectedProducts] = useState<
        Record<string, SearchableProduct>
    >({});
    const form = useForm<OrderFormData>({
        customer_name: '',
        customer_email: '',
        customer_phone: '',
        shipping_address: {
            line1: '',
            city: '',
            region: '',
            postal_code: '',
            country: 'Pakistan',
        },
        notes: '',
        items: [
            {
                product_id: null,
                product_title: '',
                quantity: '1',
                unit_price: '',
            },
        ],
        amount_upfront: '',
    });

    const orderTotal = form.data.items.reduce(
        (total, item) =>
            total +
            (Number.parseFloat(item.unit_price) || 0) *
                (Number.parseInt(item.quantity, 10) || 0),
        0,
    );
    const suggestedUpfrontCents = orderTotal * upfrontPercentage;
    const suggestedUpfront =
        Math.round(
            suggestedUpfrontCents +
                Number.EPSILON * Math.abs(suggestedUpfrontCents),
        ) / 100;
    const amountPaid = Number.parseFloat(form.data.amount_upfront) || 0;
    const pendingBalance = Math.max(0, orderTotal - amountPaid);

    useEffect(() => {
        if (!hasCustomUpfront) {
            form.setData('amount_upfront', suggestedUpfront.toFixed(2));
        }
    }, [form.setData, hasCustomUpfront, suggestedUpfront]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(store.url());
    }

    function updateItem(index: number, updates: Partial<OrderItemForm>) {
        form.setData(
            'items',
            form.data.items.map((item, itemIndex) =>
                itemIndex === index ? { ...item, ...updates } : item,
            ),
        );
    }

    function addItem() {
        form.setData('items', [
            ...form.data.items,
            {
                product_id: null,
                product_title: '',
                quantity: '1',
                unit_price: '',
            },
        ]);
        setItemKeys((keys) => [...keys, `order-item-${nextItemKey}`]);
        setNextItemKey((key) => key + 1);
    }

    function removeItem(index: number) {
        const key = itemKeys[index];
        form.setData(
            'items',
            form.data.items.filter((_, itemIndex) => itemIndex !== index),
        );
        setItemKeys((keys) =>
            keys.filter((_, itemIndex) => itemIndex !== index),
        );

        if (key) {
            setSelectedProducts((products) => {
                const nextProducts = { ...products };
                delete nextProducts[key];
                return nextProducts;
            });
        }
    }

    function formatAmount(amount: number) {
        return amount.toLocaleString('en-PK', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    return (
        <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <Head title="Create WhatsApp order" />

            <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                    <Button
                        variant="outline"
                        size="icon"
                        render={<Link href="/dashboard/orders" />}
                        aria-label="Back to orders"
                    >
                        <ArrowLeft className="size-4" />
                    </Button>
                    <Heading
                        variant="small"
                        title="Create WhatsApp order"
                        description="Record an order received outside the storefront."
                    />
                </div>
            </div>

            <form
                onSubmit={submit}
                className="grid gap-6 lg:grid-cols-[1fr_20rem]"
            >
                <div className="grid content-start gap-6">
                    <section className="grid gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2">
                        <h2 className="font-semibold sm:col-span-2">
                            Customer details
                        </h2>
                        <div className="grid gap-2">
                            <Label htmlFor="customer-name">Customer name</Label>
                            <Input
                                id="customer-name"
                                value={form.data.customer_name}
                                onChange={(event) =>
                                    form.setData(
                                        'customer_name',
                                        event.currentTarget.value,
                                    )
                                }
                                required
                            />
                            {form.errors.customer_name && (
                                <InputError
                                    message={form.errors.customer_name}
                                />
                            )}
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="customer-email">Email</Label>
                            <Input
                                id="customer-email"
                                type="email"
                                value={form.data.customer_email}
                                onChange={(event) =>
                                    form.setData(
                                        'customer_email',
                                        event.currentTarget.value,
                                    )
                                }
                                required
                            />
                            {form.errors.customer_email && (
                                <InputError
                                    message={form.errors.customer_email}
                                />
                            )}
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="customer-phone">Phone</Label>
                            <Input
                                id="customer-phone"
                                value={form.data.customer_phone}
                                onChange={(event) =>
                                    form.setData(
                                        'customer_phone',
                                        event.currentTarget.value,
                                    )
                                }
                                required
                            />
                            {form.errors.customer_phone && (
                                <InputError
                                    message={form.errors.customer_phone}
                                />
                            )}
                        </div>
                    </section>

                    <section className="grid gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2">
                        <h2 className="font-semibold sm:col-span-2">
                            Delivery address
                        </h2>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="address-line1">
                                Street address
                            </Label>
                            <Input
                                id="address-line1"
                                value={form.data.shipping_address.line1}
                                onChange={(event) =>
                                    form.setData('shipping_address', {
                                        ...form.data.shipping_address,
                                        line1: event.currentTarget.value,
                                    })
                                }
                                required
                            />
                            {form.errors['shipping_address.line1'] && (
                                <InputError
                                    message={
                                        form.errors['shipping_address.line1']
                                    }
                                />
                            )}
                        </div>
                        {(
                            [
                                ['city', 'City', true],
                                ['region', 'Region', false],
                                ['postal_code', 'Postal code', false],
                                ['country', 'Country', true],
                            ] as const
                        ).map(([name, label, required]) => (
                            <div key={name} className="grid gap-2">
                                <Label htmlFor={`address-${name}`}>
                                    {label}
                                </Label>
                                <Input
                                    id={`address-${name}`}
                                    value={form.data.shipping_address[name]}
                                    onChange={(event) =>
                                        form.setData('shipping_address', {
                                            ...form.data.shipping_address,
                                            [name]: event.currentTarget.value,
                                        })
                                    }
                                    required={required}
                                />
                                {form.errors[`shipping_address.${name}`] && (
                                    <InputError
                                        message={
                                            form.errors[
                                                `shipping_address.${name}`
                                            ] ?? ''
                                        }
                                    />
                                )}
                            </div>
                        ))}
                    </section>

                    <section className="grid gap-4 rounded-xl border bg-card p-5">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">Order items</h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Search the catalog to use a product price
                                    automatically, or enter a custom item and
                                    price.
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addItem}
                            >
                                <Plus className="size-4" />
                                Add item
                            </Button>
                        </div>
                        {form.errors.items && (
                            <InputError message={form.errors.items} />
                        )}
                        <div className="grid gap-4">
                            {form.data.items.map((item, index) => {
                                const itemKey =
                                    itemKeys[index] ?? `order-item-${index}`;
                                const selectedProduct =
                                    selectedProducts[itemKey];

                                return (
                                    <div
                                        key={itemKey}
                                        className="grid gap-4 rounded-lg border p-4"
                                    >
                                        <ProductSearch
                                            itemKey={itemKey}
                                            currencyIcon={currencyIcon}
                                            selectedProduct={selectedProduct}
                                            onSelect={(product) => {
                                                setSelectedProducts(
                                                    (products) => ({
                                                        ...products,
                                                        [itemKey]: product,
                                                    }),
                                                );
                                                updateItem(index, {
                                                    product_id: product.id,
                                                    product_title:
                                                        product.title,
                                                    unit_price:
                                                        product.unit_price?.toFixed(
                                                            2,
                                                        ) ?? '',
                                                });
                                            }}
                                            onClear={() => {
                                                setSelectedProducts(
                                                    (products) => {
                                                        const nextProducts = {
                                                            ...products,
                                                        };
                                                        delete nextProducts[
                                                            itemKey
                                                        ];
                                                        return nextProducts;
                                                    },
                                                );
                                                updateItem(index, {
                                                    product_id: null,
                                                    product_title: '',
                                                    unit_price: '',
                                                });
                                            }}
                                        />
                                        {form.errors[
                                            `items.${index}.product_id`
                                        ] && (
                                            <InputError
                                                message={
                                                    form.errors[
                                                        `items.${index}.product_id`
                                                    ]
                                                }
                                            />
                                        )}
                                        <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_7rem_9rem_auto]">
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`item-title-${index}`}
                                                >
                                                    Item description
                                                </Label>
                                                <Input
                                                    id={`item-title-${index}`}
                                                    value={item.product_title}
                                                    onChange={(event) =>
                                                        updateItem(index, {
                                                            product_title:
                                                                event
                                                                    .currentTarget
                                                                    .value,
                                                        })
                                                    }
                                                    required
                                                />
                                                {form.errors[
                                                    `items.${index}.product_title`
                                                ] && (
                                                    <InputError
                                                        message={
                                                            form.errors[
                                                                `items.${index}.product_title`
                                                            ]
                                                        }
                                                    />
                                                )}
                                            </div>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`item-quantity-${index}`}
                                                >
                                                    Quantity
                                                </Label>
                                                <Input
                                                    id={`item-quantity-${index}`}
                                                    type="number"
                                                    min="1"
                                                    step="1"
                                                    value={item.quantity}
                                                    onChange={(event) =>
                                                        updateItem(index, {
                                                            quantity:
                                                                event
                                                                    .currentTarget
                                                                    .value,
                                                        })
                                                    }
                                                    required
                                                />
                                                {form.errors[
                                                    `items.${index}.quantity`
                                                ] && (
                                                    <InputError
                                                        message={
                                                            form.errors[
                                                                `items.${index}.quantity`
                                                            ]
                                                        }
                                                    />
                                                )}
                                            </div>
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`item-price-${index}`}
                                                >
                                                    Unit price ({currencyIcon})
                                                </Label>
                                                <Input
                                                    id={`item-price-${index}`}
                                                    type="number"
                                                    min="0.01"
                                                    step="0.01"
                                                    value={item.unit_price}
                                                    disabled={
                                                        selectedProduct !==
                                                            undefined &&
                                                        selectedProduct.unit_price !==
                                                            null
                                                    }
                                                    onChange={(event) =>
                                                        updateItem(index, {
                                                            unit_price:
                                                                event
                                                                    .currentTarget
                                                                    .value,
                                                        })
                                                    }
                                                    required
                                                />
                                                {form.errors[
                                                    `items.${index}.unit_price`
                                                ] && (
                                                    <InputError
                                                        message={
                                                            form.errors[
                                                                `items.${index}.unit_price`
                                                            ]
                                                        }
                                                    />
                                                )}
                                                {selectedProduct && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {selectedProduct.unit_price ===
                                                        null
                                                            ? 'No catalog price. Enter a custom unit price.'
                                                            : 'Using the catalog price.'}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="flex items-end">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Remove item ${index + 1}`}
                                                    disabled={
                                                        form.data.items
                                                            .length === 1
                                                    }
                                                    onClick={() =>
                                                        removeItem(index)
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>

                    <section className="grid gap-2 rounded-xl border bg-card p-5">
                        <Label htmlFor="order-notes">Order notes</Label>
                        <textarea
                            id="order-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.currentTarget.value)
                            }
                            rows={3}
                            className="w-full rounded-lg border border-input bg-transparent px-3 py-2 text-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                        />
                        {form.errors.notes && (
                            <InputError message={form.errors.notes} />
                        )}
                    </section>
                </div>

                <aside className="grid content-start gap-4">
                    <section className="grid gap-4 rounded-xl border bg-card p-5">
                        <div>
                            <h2 className="font-semibold">Payment</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                The suggested upfront is {upfrontPercentage}% of
                                the order total. Adjust it to match the amount
                                received; the pending balance updates
                                automatically.
                            </p>
                        </div>
                        <div className="flex justify-between border-t pt-3 text-sm">
                            <span className="text-muted-foreground">
                                Order total
                            </span>
                            <span className="font-semibold">
                                {currencyIcon}
                                {formatAmount(orderTotal)}
                            </span>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="amount-upfront">
                                Upfront payment received ({currencyIcon})
                            </Label>
                            <p className="text-xs text-muted-foreground">
                                Suggested {upfrontPercentage}%: {currencyIcon}
                                {formatAmount(suggestedUpfront)}
                            </p>
                            <Input
                                id="amount-upfront"
                                type="number"
                                min="0"
                                max={orderTotal}
                                step="0.01"
                                value={form.data.amount_upfront}
                                onChange={(event) => {
                                    setHasCustomUpfront(true);
                                    form.setData(
                                        'amount_upfront',
                                        event.currentTarget.value,
                                    );
                                }}
                                required
                            />
                            {form.errors.amount_upfront && (
                                <InputError
                                    message={form.errors.amount_upfront}
                                />
                            )}
                        </div>
                        <div className="flex justify-between border-t pt-3 text-sm">
                            <span className="text-muted-foreground">
                                Pending balance
                            </span>
                            <span className="font-bold">
                                {currencyIcon}
                                {formatAmount(pendingBalance)}
                            </span>
                        </div>
                    </section>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Creating order...'
                            : 'Create WhatsApp order'}
                    </Button>
                </aside>
            </form>
        </div>
    );
}

OrderCreate.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Orders', href: '/dashboard/orders' },
        { title: 'Create WhatsApp order', href: '/dashboard/orders/create' },
    ],
};

type ProductSearchProps = {
    itemKey: string;
    currencyIcon: string;
    selectedProduct: SearchableProduct | undefined;
    onSelect: (product: SearchableProduct) => void;
    onClear: () => void;
};

function ProductSearch({
    itemKey,
    currencyIcon,
    selectedProduct,
    onSelect,
    onClear,
}: ProductSearchProps) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SearchableProduct[]>([]);
    const [isLoading, setIsLoading] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        const normalizedQuery = query.trim();
        if (normalizedQuery.length < 2) {
            setResults([]);
            setIsLoading(false);
            setError('');
            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(async () => {
            setIsLoading(true);
            setError('');

            try {
                const response = await fetch(
                    searchProducts.url({ query: { q: normalizedQuery } }),
                    {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    },
                );

                if (!response.ok) {
                    throw new Error(
                        `Product search request failed with status ${response.status}.`,
                    );
                }

                const payload: { products: SearchableProduct[] } =
                    await response.json();
                setResults(payload.products);
            } catch (searchError) {
                if (controller.signal.aborted) {
                    return;
                }

                console.error('Product search failed.', searchError);
                setError('Could not search products. Please try again.');
                setResults([]);
            } finally {
                if (!controller.signal.aborted) {
                    setIsLoading(false);
                }
            }
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [query]);

    return (
        <div className="grid gap-2">
            <Label htmlFor={`product-search-${itemKey}`}>
                Find an existing product
            </Label>
            <Input
                id={`product-search-${itemKey}`}
                value={query}
                onChange={(event) => setQuery(event.currentTarget.value)}
                placeholder="Search by product name or SKU..."
                autoComplete="off"
            />
            {isLoading && (
                <p className="text-xs text-muted-foreground">
                    Searching products...
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            {results.length > 0 && (
                <div className="grid max-h-52 gap-1 overflow-y-auto rounded-lg border bg-popover p-1">
                    {results.map((product) => (
                        <button
                            key={product.id}
                            type="button"
                            className="flex items-center justify-between gap-4 rounded-md px-3 py-2 text-left text-sm hover:bg-accent"
                            onClick={() => {
                                onSelect(product);
                                setQuery('');
                                setResults([]);
                            }}
                        >
                            <span className="min-w-0">
                                <span className="block truncate font-medium">
                                    {product.title}
                                </span>
                                {product.sku && (
                                    <span className="block text-xs text-muted-foreground">
                                        SKU: {product.sku}
                                    </span>
                                )}
                            </span>
                            <span className="shrink-0 text-muted-foreground">
                                {product.unit_price === null
                                    ? 'Custom price'
                                    : `${currencyIcon}${product.unit_price.toLocaleString(
                                          'en-PK',
                                          {
                                              minimumFractionDigits: 2,
                                              maximumFractionDigits: 2,
                                          },
                                      )}`}
                            </span>
                        </button>
                    ))}
                </div>
            )}
            {query.trim().length >= 2 &&
                !isLoading &&
                results.length === 0 &&
                !error && (
                    <p className="text-xs text-muted-foreground">
                        No matching products found.
                    </p>
                )}
            {selectedProduct && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted px-3 py-2 text-sm">
                    <span>
                        Selected: <strong>{selectedProduct.title}</strong>
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={onClear}
                    >
                        Remove product
                    </Button>
                </div>
            )}
        </div>
    );
}
