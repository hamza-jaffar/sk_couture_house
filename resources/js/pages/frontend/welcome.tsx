import SeoHead from '@/components/frontend/seo-head';
import LucideIcon from '@/components/ui/lucide-icon';
import { PlatformSettings, ProductRecord } from '@/types';
import { Deferred, Link, useForm, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import {
    ArrowRight,
    ChevronLeft,
    ChevronRight,
    ShoppingBag,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { SlideBanner } from '@/types/frontend';

interface Product {
    id: number;
    title: string;
    slug: string;
    price: number;
    sale_price: number | null;
    type: string;
    is_featured: boolean;
    images: string[];
    category: { name: string; slug: string; order_type: string } | null;
    order_type: string;
}

interface Collection {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    image_url: string | null;
    banner_url: string | null;
    items_count: number;
}

interface Props {
    banners?: SlideBanner[];
    featuredProducts?: Product[];
    collections?: Collection[];
    newArrivals?: Product[];
}

// ─── Product Card Component ──────────────────────────────────────────────────

function ProductCard({
    product,
    currencyIcon,
}: {
    product: Product;
    currencyIcon: string;
}) {
    const isWhatsApp =
        product.order_type === 'whatsapp' ||
        product.category?.order_type === 'whatsapp';
    const isOnSale =
        !isWhatsApp &&
        product.sale_price !== null &&
        product.sale_price < product.price;
    const displayPrice = isOnSale ? product.sale_price! : product.price;

    return (
        <Link href={`/products/${product.slug}`} className="group block">
            <div className="relative aspect-3/4 overflow-hidden bg-neutral-100">
                {product.images[0] ? (
                    <img
                        src={product.images[0]}
                        alt={product.title}
                        className="h-full w-full object-cover object-top transition-transform duration-700 ease-out group-hover:scale-105"
                    />
                ) : (
                    <div className="flex h-full items-center justify-center">
                        <ShoppingBag className="h-10 w-10 text-neutral-300" />
                    </div>
                )}

                {isOnSale && (
                    <span className="absolute top-3 left-3 bg-rose-600 px-2.5 py-0.5 text-[10px] font-semibold tracking-widest text-white uppercase shadow-sm">
                        Sale
                    </span>
                )}
            </div>

            <div className="mt-3 space-y-1">
                {product.category && (
                    <p className="text-[11px] font-medium tracking-widest text-neutral-400 uppercase">
                        {product.category.name}
                    </p>
                )}
                <p className="line-clamp-1 text-sm font-medium text-neutral-900 transition-colors group-hover:text-neutral-600">
                    {product.title}
                </p>
                {isWhatsApp ? (
                    <p className="text-sm font-semibold text-neutral-700">
                        Price on WhatsApp
                    </p>
                ) : (
                    <div className="flex items-center gap-2">
                        <span className="text-sm font-semibold text-neutral-900">
                            {currencyIcon}
                            {displayPrice.toLocaleString('en-PK', {
                                minimumFractionDigits: 0,
                            })}
                        </span>
                        {isOnSale && (
                            <span className="text-xs text-neutral-400 line-through">
                                {currencyIcon}
                                {product.price.toLocaleString('en-PK', {
                                    minimumFractionDigits: 0,
                                })}
                            </span>
                        )}
                    </div>
                )}
            </div>
        </Link>
    );
}

// ─── Collection Card Component ───────────────────────────────────────────────

function CollectionCard({ collection }: { collection: Collection }) {
    return (
        <Link
            href={`/collections/${collection.slug}`}
            className="group relative block aspect-[3/4] overflow-hidden bg-neutral-100"
        >
            {collection.image_url ? (
                <img
                    src={collection.image_url}
                    alt={collection.name}
                    className="h-full w-full object-cover object-top transition-transform duration-700 ease-out group-hover:scale-105"
                />
            ) : (
                <div className="h-full w-full bg-neutral-200" />
            )}
            <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/20 to-transparent transition-opacity group-hover:from-black/85" />
            <div className="absolute right-0 bottom-0 left-0 p-5 sm:p-6">
                <p className="text-lg font-semibold tracking-tight text-white">
                    {collection.name}
                </p>
                <p className="mt-1 text-xs tracking-widest text-white/70 uppercase">
                    {collection.items_count}{' '}
                    {collection.items_count === 1 ? 'Design' : 'Designs'}
                </p>
                <span className="mt-3 inline-flex items-center gap-1.5 text-xs font-medium tracking-widest text-white/90 uppercase transition-all group-hover:gap-2.5">
                    Explore{' '}
                    <ArrowRight className="h-3 w-3 transition-transform group-hover:translate-x-0.5" />
                </span>
            </div>
        </Link>
    );
}

// ─── Section Header ──────────────────────────────────────────────────────────

function SectionHeader({
    badge,
    title,
    subtitle,
    href,
    linkLabel,
}: {
    badge?: string;
    title: string;
    subtitle?: string;
    href?: string;
    linkLabel?: string;
}) {
    return (
        <div className="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                {badge && (
                    <span className="mb-2 inline-block text-[11px] font-semibold tracking-[0.2em] text-neutral-400 uppercase">
                        {badge}
                    </span>
                )}
                <h2 className="font-serif text-3xl font-normal tracking-tight text-neutral-900 sm:text-4xl">
                    {title}
                </h2>
                {subtitle && (
                    <p className="mt-1 text-sm text-neutral-500">{subtitle}</p>
                )}
            </div>
            {href && linkLabel && (
                <Link
                    href={href}
                    className="hidden items-center gap-1.5 text-sm font-semibold tracking-wide text-neutral-900 underline-offset-4 transition-colors hover:underline sm:inline-flex"
                >
                    {linkLabel} <ArrowRight className="h-4 w-4" />
                </Link>
            )}
        </div>
    );
}

function FeaturedProductEdit({
    products,
    currencyIcon,
    badge,
    title,
    subtitle,
    ctaLabel,
}: {
    products: Product[];
    currencyIcon: string;
    badge: string;
    title: string;
    subtitle: string;
    ctaLabel: string;
}) {
    const [leadProduct, ...otherProducts] = products.slice(0, 5);

    return (
        <section className="mx-auto max-w-screen-xl px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
            <SectionHeader
                badge={badge}
                title={title}
                subtitle={subtitle}
                href="/collections"
                linkLabel={ctaLabel}
            />
            {leadProduct ? (
                <div className="grid gap-5 md:grid-cols-2">
                    <Link
                        href={`/products/${leadProduct.slug}`}
                        className={`group relative min-h-[28rem] overflow-hidden bg-neutral-100 ${
                            otherProducts.length === 0 ? 'md:col-span-2' : ''
                        }`}
                    >
                        {leadProduct.images[0] ? (
                            <img
                                src={leadProduct.images[0]}
                                alt={leadProduct.title}
                                className="absolute inset-0 size-full object-cover object-top transition-transform duration-700 ease-out group-hover:scale-105"
                            />
                        ) : (
                            <div className="absolute inset-0 grid place-items-center">
                                <ShoppingBag className="size-12 text-neutral-300" />
                            </div>
                        )}
                        <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-black/10 to-transparent" />
                        <div className="absolute right-6 bottom-6 left-6 flex items-end justify-between gap-4 text-white sm:right-8 sm:bottom-8 sm:left-8">
                            <div>
                                {leadProduct.category && (
                                    <p className="mb-2 text-[11px] font-medium tracking-[0.18em] text-white/75 uppercase">
                                        {leadProduct.category.name}
                                    </p>
                                )}
                                <h3 className="font-serif text-2xl leading-tight sm:text-3xl">
                                    {leadProduct.title}
                                </h3>
                                <p className="mt-2 text-sm font-medium">
                                    {leadProduct.order_type === 'whatsapp' ||
                                    leadProduct.category?.order_type ===
                                        'whatsapp'
                                        ? 'Price on WhatsApp'
                                        : `${currencyIcon}${(leadProduct.sale_price ?? leadProduct.price).toLocaleString('en-PK')}`}
                                </p>
                            </div>
                            <span className="grid size-11 shrink-0 place-items-center border border-white/70 transition-colors group-hover:bg-white group-hover:text-neutral-900">
                                <ArrowRight className="size-4" />
                            </span>
                        </div>
                    </Link>
                    {otherProducts.length > 0 && (
                        <div className="grid grid-cols-2 gap-x-4 gap-y-7 sm:gap-x-6">
                            {otherProducts.map((product) => (
                                <ProductCard
                                    key={product.id}
                                    product={product}
                                    currencyIcon={currencyIcon}
                                />
                            ))}
                        </div>
                    )}
                </div>
            ) : (
                <div className="border border-neutral-200 bg-neutral-50 px-6 py-12 text-center sm:py-16">
                    <p className="font-serif text-2xl text-neutral-900">
                        Discover your next favorite piece.
                    </p>
                    <Link
                        href="/collections"
                        className="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-neutral-900 underline underline-offset-4"
                    >
                        {ctaLabel}
                        <ArrowRight className="size-4" />
                    </Link>
                </div>
            )}
        </section>
    );
}

// ─── Hero Slider Component ───────────────────────────────────────────────────

function HeroSlider({
    banners,
    storeName,
    tagline,
    fallbackImage,
    heroBadge,
}: {
    banners?: SlideBanner[];
    storeName: string;
    tagline: string;
    fallbackImage: string | null;
    heroBadge: string;
}) {
    const slides = banners && banners.length > 0 ? banners : null;
    const [currentIndex, setCurrentIndex] = useState(0);
    const [isPaused, setIsPaused] = useState(false);
    const timerRef = useRef<NodeJS.Timeout | null>(null);

    const totalSlides = slides?.length ?? 1;

    // Auto-advance slider every 6 seconds unless paused
    useEffect(() => {
        if (!slides || totalSlides <= 1 || isPaused) {
            return;
        }

        timerRef.current = setInterval(() => {
            setCurrentIndex((prev) => (prev + 1) % totalSlides);
        }, 6000);

        return () => {
            if (timerRef.current) clearInterval(timerRef.current);
        };
    }, [slides, totalSlides, isPaused]);

    const prevSlide = () => {
        if (!slides) return;
        setCurrentIndex((prev) => (prev - 1 + totalSlides) % totalSlides);
    };

    const nextSlide = () => {
        if (!slides) return;
        setCurrentIndex((prev) => (prev + 1) % totalSlides);
    };

    // If no banners configured, render high-aesthetic fallback hero
    if (!slides) {
        return (
            <section className="relative flex min-h-[70svh] items-end overflow-hidden bg-neutral-950 text-white sm:min-h-[90vh]">
                {fallbackImage && (
                    <img
                        src={fallbackImage}
                        alt={storeName}
                        className="absolute inset-0 h-full w-full object-cover object-center opacity-70"
                    />
                )}
                <div className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/35 to-black/20" />
                <div className="relative z-10 w-full px-6 pb-20 sm:px-12 lg:px-20">
                    <p className="mb-3 text-xs font-semibold tracking-[0.25em] text-white/70 uppercase">
                        {heroBadge}
                    </p>
                    <h1 className="max-w-full font-serif text-4xl leading-tight font-normal tracking-tight [overflow-wrap:anywhere] break-words text-white sm:max-w-3xl sm:text-6xl lg:text-7xl">
                        {storeName}
                    </h1>
                    <p className="mt-4 max-w-lg text-base leading-relaxed text-white/80 sm:text-lg">
                        {tagline}
                    </p>
                    <div className="mt-8 flex flex-wrap gap-4">
                        <Link
                            href="/collections"
                            className="inline-flex items-center gap-2 bg-white px-8 py-3.5 text-sm font-semibold tracking-wide text-neutral-900 transition-colors hover:bg-neutral-100"
                        >
                            Shop Collections <ArrowRight className="h-4 w-4" />
                        </Link>
                    </div>
                </div>
            </section>
        );
    }

    const currentSlide = slides[currentIndex];
    const isDarkText = currentSlide.text_color === 'dark';
    const textAlignment =
        currentSlide.text_position === 'center'
            ? 'items-center text-center'
            : currentSlide.text_position === 'right'
              ? 'items-end text-right ml-auto'
              : 'items-start text-left';

    return (
        <section
            className="group relative aspect-video overflow-hidden bg-neutral-950"
            onMouseEnter={() => setIsPaused(true)}
            onMouseLeave={() => setIsPaused(false)}
        >
            {/* Background Media */}
            {slides.map((slide, index) => {
                const isActive = index === currentIndex;
                return (
                    <div
                        key={slide.id}
                        className={`absolute inset-0 transition-opacity duration-1000 ease-in-out ${
                            isActive
                                ? 'z-0 opacity-100'
                                : 'pointer-events-none -z-10 opacity-0'
                        }`}
                    >
                        {slide.media_type === 'video' ? (
                            slide.media_url && (
                                <video
                                    src={slide.media_url}
                                    autoPlay
                                    loop
                                    muted
                                    playsInline
                                    className="h-full w-full object-contain object-center"
                                />
                            )
                        ) : slide.media_url ? (
                            <img
                                src={slide.media_url}
                                alt={slide.title ?? storeName}
                                className="h-full w-full object-contain object-center"
                            />
                        ) : null}

                        {/* Aesthetic Gradient Overlay */}
                        <div
                            className={`absolute inset-0 ${
                                isDarkText
                                    ? 'bg-gradient-to-t from-white/70 via-white/30 to-transparent'
                                    : 'bg-gradient-to-t from-black/85 via-black/40 to-black/20'
                            }`}
                        />
                    </div>
                );
            })}

            {/* Slide Content Layer */}
            <div className="relative z-10 flex aspect-video flex-col justify-end px-5 pb-10 sm:px-12 sm:pb-20 lg:px-20">
                <div
                    className={`flex w-full max-w-2xl flex-col ${textAlignment}`}
                >
                    {currentSlide.subtitle && (
                        <p
                            className={`mb-3 max-w-full text-[10px] font-semibold tracking-[0.18em] break-words uppercase sm:text-xs sm:tracking-[0.25em] ${
                                isDarkText
                                    ? 'text-neutral-700'
                                    : 'text-white/80'
                            }`}
                        >
                            {currentSlide.subtitle}
                        </p>
                    )}

                    {currentSlide.title && (
                        <h1
                            className={`max-w-full font-serif text-4xl leading-tight font-normal tracking-tight [overflow-wrap:anywhere] break-words sm:text-6xl lg:text-7xl ${
                                isDarkText ? 'text-neutral-900' : 'text-white'
                            }`}
                        >
                            {currentSlide.title}
                        </h1>
                    )}

                    {currentSlide.description && (
                        <p
                            className={`mt-4 max-w-full text-sm leading-relaxed sm:max-w-lg sm:text-lg ${
                                isDarkText
                                    ? 'text-neutral-700'
                                    : 'text-white/85'
                            }`}
                        >
                            {currentSlide.description}
                        </p>
                    )}

                    {/* Action Buttons */}
                    <div className="mt-6 flex flex-wrap gap-3 sm:mt-8 sm:gap-4">
                        {currentSlide.button_text &&
                            currentSlide.button_url && (
                                <Link
                                    href={currentSlide.button_url}
                                    className={`inline-flex items-center gap-2 px-5 py-3 text-xs font-semibold tracking-wide shadow-sm transition-all sm:px-8 sm:py-3.5 sm:text-sm ${
                                        isDarkText
                                            ? 'bg-neutral-900 text-white hover:bg-neutral-800'
                                            : 'bg-white text-neutral-900 hover:bg-neutral-100'
                                    }`}
                                >
                                    {currentSlide.button_text}{' '}
                                    <ArrowRight className="h-4 w-4" />
                                </Link>
                            )}

                        {currentSlide.secondary_button_text &&
                            currentSlide.secondary_button_url && (
                                <Link
                                    href={currentSlide.secondary_button_url}
                                    className={`inline-flex items-center gap-2 border px-5 py-3 text-xs font-semibold tracking-wide transition-colors sm:px-8 sm:py-3.5 sm:text-sm ${
                                        isDarkText
                                            ? 'border-neutral-900 text-neutral-900 hover:bg-neutral-900/10'
                                            : 'border-white/70 text-white hover:bg-white/10'
                                    }`}
                                >
                                    {currentSlide.secondary_button_text}
                                </Link>
                            )}
                    </div>
                </div>
            </div>

            {/* Slider Navigation Controls (Arrow Buttons & Dots) */}
            {totalSlides > 1 && (
                <>
                    <button
                        type="button"
                        onClick={prevSlide}
                        aria-label="Previous slide"
                        className="absolute top-1/2 left-3 z-20 -translate-y-1/2 rounded-full bg-black/30 p-2 text-white opacity-100 backdrop-blur-md transition-opacity hover:bg-black/60 sm:left-6 sm:p-2.5 sm:opacity-0 sm:group-hover:opacity-100"
                    >
                        <ChevronLeft className="h-5 w-5" />
                    </button>

                    <button
                        type="button"
                        onClick={nextSlide}
                        aria-label="Next slide"
                        className="absolute top-1/2 right-3 z-20 -translate-y-1/2 rounded-full bg-black/30 p-2 text-white opacity-100 backdrop-blur-md transition-opacity hover:bg-black/60 sm:right-6 sm:p-2.5 sm:opacity-0 sm:group-hover:opacity-100"
                    >
                        <ChevronRight className="h-5 w-5" />
                    </button>

                    {/* Pagination Dots */}
                    <div className="absolute bottom-6 left-1/2 z-20 flex -translate-x-1/2 items-center gap-2">
                        {slides.map((_, idx) => (
                            <button
                                key={idx}
                                type="button"
                                onClick={() => setCurrentIndex(idx)}
                                aria-label={`Go to slide ${idx + 1}`}
                                className={`h-1.5 rounded-full transition-all ${
                                    idx === currentIndex
                                        ? 'w-8 bg-white'
                                        : 'w-2 bg-white/40 hover:bg-white/75'
                                }`}
                            />
                        ))}
                    </div>
                </>
            )}
        </section>
    );
}

// ─── Main Welcome Page Component ─────────────────────────────────────────────

export default function Welcome({
    banners,
    featuredProducts = [],
    collections = [],
    newArrivals = [],
}: Props) {
    const { settings } = usePage<{ settings?: PlatformSettings }>().props;

    const storeName = settings?.general?.name || 'SK Couture House';
    const tagline =
        settings?.general?.tagline ||
        settings?.general?.description ||
        'Curated fashion for the modern woman';
    const currencyIcon = settings?.general?.currency_icon || 'Rs.';
    const fallbackImage = settings?.seo?.og_image_url || null;

    // Storefront editable text from settings with safe defaults
    const sf = settings?.storefront ?? {};
    const heroBadge = sf.hero_badge || 'New Collection';
    const featuredBadge = sf.featured_badge || 'Featured Pieces';
    const featuredTitle = sf.featured_title || 'Featured Pieces';
    const featuredSubtitle =
        sf.featured_subtitle || 'Handpicked styles from our latest arrivals';
    const featuredCtaLabel = sf.featured_cta_label || 'View All Pieces';
    const collectionsTitle = sf.collections_title || 'Shop by Collection';
    const collectionsSubtitle =
        sf.collections_subtitle || 'Browse our curated categories';
    const newArrivalsTitle = sf.new_arrivals_title || 'New Arrivals';
    const newArrivalsSubtitle =
        sf.new_arrivals_subtitle || 'The freshest additions to our studio';
    const showcaseProducts =
        featuredProducts.length > 0 ? featuredProducts : newArrivals;
    const showcaseProductIds = new Set(
        showcaseProducts.slice(0, 5).map((product) => product.id),
    );
    const remainingNewArrivals = newArrivals.filter(
        (product) => !showcaseProductIds.has(product.id),
    );

    // Value Promises
    const promise1 = {
        icon: sf.promise_1_icon || 'Truck',
        title: sf.promise_1_title || 'Nationwide Delivery',
        desc: sf.promise_1_desc || 'Fast & reliable shipping across Pakistan',
    };
    const promise2 = {
        icon: sf.promise_2_icon || 'Scissors',
        title: sf.promise_2_title || 'Premium Fabric',
        desc: sf.promise_2_desc || 'Carefully sourced quality materials',
    };
    const promise3 = {
        icon: sf.promise_3_icon || 'RotateCcw',
        title: sf.promise_3_title || 'Easy Returns',
        desc: sf.promise_3_desc || 'Hassle-free returns within 7 days',
    };
    const promise4 = {
        icon: sf.promise_4_icon || 'MessageCircle',
        title: sf.promise_4_title || 'Customer Support',
        desc: sf.promise_4_desc || "We're available to help you",
    };

    // Newsletter & Footer Text
    const newsletterTitle = sf.newsletter_title || 'News from the studio';
    const newsletterDesc =
        sf.newsletter_desc ||
        'New collections and studio updates, shared occasionally.';

    // Newsletter Form
    const {
        data: newsletterForm,
        setData: setNewsletterData,
        post: postNewsletter,
        processing: newsletterProcessing,
        reset: resetNewsletterForm,
    } = useForm({
        email: '',
    });

    const handleNewsletterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        postNewsletter('/newsletter/subscribe', {
            preserveScroll: true,
            onSuccess: () => {
                resetNewsletterForm('email');
            },
            onError: (errs) => {
                if (errs.email) {
                    toast.error(errs.email);
                } else {
                    toast.error('Unable to subscribe. Please try again.');
                }
            },
        });
    };

    // SEO Meta
    const homeTitle = settings?.seo?.home_title || storeName;
    const homeDescription =
        settings?.seo?.home_description ||
        settings?.seo?.meta_description ||
        tagline;
    const homeKeywords =
        settings?.seo?.home_keywords || settings?.seo?.meta_keywords;

    return (
        <>
            <SeoHead
                rawTitle={homeTitle}
                description={homeDescription}
                keywords={homeKeywords}
                ogType="website"
            />

            <div className="min-h-screen overflow-x-hidden bg-[#fffdfa] text-neutral-900">
                {/* ── 1. Deferred Hero Slider ────────────────────────────── */}
                <Deferred
                    data="banners"
                    fallback={
                        <section className="relative flex min-h-[70svh] animate-pulse items-end bg-neutral-900 text-white sm:min-h-[90vh]">
                            <div className="w-full space-y-4 px-6 pb-20 sm:px-12 lg:px-20">
                                <div className="h-4 w-32 rounded bg-white/20" />
                                <div className="h-14 w-3/4 max-w-xl rounded bg-white/20" />
                                <div className="h-4 w-1/2 max-w-md rounded bg-white/20" />
                            </div>
                        </section>
                    }
                >
                    <HeroSlider
                        banners={banners}
                        storeName={storeName}
                        tagline={tagline}
                        fallbackImage={fallbackImage}
                        heroBadge={heroBadge}
                    />
                </Deferred>

                {/* ── 2. Quick Category Bar ──────────────────────────────── */}
                <div className="border-b border-neutral-100 bg-neutral-50/70 py-4">
                    <div className="mx-auto max-w-screen-xl px-4 sm:px-6 lg:px-8">
                        <div className="flex scrollbar-none items-center gap-2 overflow-x-auto py-1">
                            <span className="pr-2 text-xs font-semibold tracking-wider whitespace-nowrap text-neutral-400 uppercase">
                                Browse:
                            </span>
                            <Link
                                href="/collections"
                                className="rounded-sm border border-neutral-200 bg-white px-4 py-1.5 text-xs font-medium whitespace-nowrap text-neutral-800 transition-colors hover:border-neutral-900 hover:bg-neutral-900 hover:text-white"
                            >
                                All Collections
                            </Link>
                            {collections.map((c) => (
                                <Link
                                    key={c.id}
                                    href={`/collections/${c.slug}`}
                                    className="rounded-sm border border-neutral-200 bg-white px-4 py-1.5 text-xs font-medium whitespace-nowrap text-neutral-800 transition-colors hover:border-neutral-900 hover:bg-neutral-900 hover:text-white"
                                >
                                    {c.name}
                                </Link>
                            ))}
                        </div>
                    </div>
                </div>

                {/* ── 3. Deferred Featured Products ──────────────────────── */}
                <Deferred
                    data="featuredProducts"
                    fallback={
                        <section className="mx-auto max-w-screen-xl px-4 py-16 sm:px-6 lg:px-8">
                            <div className="mb-8 h-8 w-48 animate-pulse rounded bg-neutral-200" />
                            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                                {[1, 2, 3, 4].map((i) => (
                                    <div
                                        key={i}
                                        className="aspect-[3/4] animate-pulse rounded bg-neutral-100"
                                    />
                                ))}
                            </div>
                        </section>
                    }
                >
                    <FeaturedProductEdit
                        products={showcaseProducts}
                        currencyIcon={currencyIcon}
                        badge={featuredBadge}
                        title={featuredTitle}
                        subtitle={featuredSubtitle}
                        ctaLabel={featuredCtaLabel}
                    />
                </Deferred>

                {/* ── 4. Deferred Collections Grid ───────────────────────── */}
                <Deferred
                    data="collections"
                    fallback={
                        <section className="bg-neutral-50 py-16">
                            <div className="mx-auto max-w-screen-xl px-4">
                                <div className="mb-8 h-8 w-48 animate-pulse rounded bg-neutral-200" />
                                <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
                                    {[1, 2, 3].map((i) => (
                                        <div
                                            key={i}
                                            className="aspect-[3/4] animate-pulse rounded bg-neutral-200"
                                        />
                                    ))}
                                </div>
                            </div>
                        </section>
                    }
                >
                    {collections.length > 0 && (
                        <section className="bg-neutral-50/80 py-16 lg:py-20">
                            <div className="mx-auto max-w-screen-xl px-4 sm:px-6 lg:px-8">
                                <SectionHeader
                                    title={collectionsTitle}
                                    subtitle={collectionsSubtitle}
                                    href="/collections"
                                    linkLabel="Browse All"
                                />
                                <div className="grid grid-cols-2 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    {collections
                                        .slice(0, 6)
                                        .map((collection) => (
                                            <CollectionCard
                                                key={collection.id}
                                                collection={collection}
                                            />
                                        ))}
                                </div>
                            </div>
                        </section>
                    )}
                </Deferred>

                {/* ── 5. Deferred New Arrivals Section ───────────────────── */}
                <Deferred
                    data="newArrivals"
                    fallback={
                        <section className="mx-auto max-w-screen-xl border-t border-neutral-100 px-4 py-16 sm:px-6 lg:px-8">
                            <div className="mb-8 h-8 w-48 animate-pulse rounded bg-neutral-200" />
                            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                                {[1, 2, 3, 4].map((i) => (
                                    <div
                                        key={i}
                                        className="aspect-[3/4] animate-pulse rounded bg-neutral-100"
                                    />
                                ))}
                            </div>
                        </section>
                    }
                >
                    {remainingNewArrivals.length > 0 && (
                        <section className="mx-auto max-w-screen-xl border-t border-neutral-100 px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
                            <SectionHeader
                                badge="Latest Additions"
                                title={newArrivalsTitle}
                                subtitle={newArrivalsSubtitle}
                                href="/collections"
                                linkLabel="Shop New Arrivals"
                            />
                            <div className="grid grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                                {remainingNewArrivals.map((product) => (
                                    <ProductCard
                                        key={product.id}
                                        product={product}
                                        currencyIcon={currencyIcon}
                                    />
                                ))}
                            </div>
                        </section>
                    )}
                </Deferred>

                {/* ── 6. Value Promises Strip ────────────────────────────── */}
                <section className="border-y border-neutral-200 bg-[#f7f4ef] py-8 sm:py-10">
                    <div className="mx-auto max-w-screen-xl px-4 sm:px-6 lg:px-8">
                        <div className="grid grid-cols-1 divide-y divide-neutral-200 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4">
                            {[promise1, promise2, promise3, promise4].map(
                                (item) => (
                                    <div
                                        key={item.title}
                                        className="flex items-center gap-4 px-2 py-5 sm:px-5 sm:py-3"
                                    >
                                        <div className="flex size-10 shrink-0 items-center justify-center border border-neutral-300 bg-white text-neutral-700">
                                            <LucideIcon
                                                name={item.icon}
                                                className="size-4"
                                                strokeWidth={1.5}
                                            />
                                        </div>
                                        <div className="space-y-0.5">
                                            <p className="text-xs font-semibold text-neutral-900">
                                                {item.title}
                                            </p>
                                            <p className="text-xs leading-relaxed text-neutral-500">
                                                {item.desc}
                                            </p>
                                        </div>
                                    </div>
                                ),
                            )}
                        </div>
                    </div>
                </section>

                {/* ── 7. VIP Atelier Newsletter Club ─────────────────────── */}
                <section className="border-t border-neutral-200 bg-white py-16 sm:py-20">
                    <div className="mx-auto max-w-2xl px-4 text-center sm:px-6">
                        <span className="text-xs font-medium tracking-[0.18em] text-neutral-500 uppercase">
                            Newsletter
                        </span>
                        <h2 className="mt-2 font-serif text-3xl font-normal tracking-tight text-neutral-900 sm:text-4xl">
                            {newsletterTitle}
                        </h2>
                        <p className="mt-3 text-sm leading-relaxed text-neutral-500">
                            {newsletterDesc}
                        </p>
                        <form
                            onSubmit={handleNewsletterSubmit}
                            className="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-center"
                        >
                            <input
                                type="email"
                                required
                                value={newsletterForm.email}
                                onChange={(e) =>
                                    setNewsletterData('email', e.target.value)
                                }
                                disabled={newsletterProcessing}
                                placeholder="Enter your email address"
                                className="h-11 rounded-none border border-neutral-300 px-4 text-sm text-neutral-900 placeholder:text-neutral-400 focus:border-neutral-900 focus:outline-none disabled:opacity-60 sm:w-80"
                            />
                            <button
                                type="submit"
                                disabled={newsletterProcessing}
                                className="h-11 bg-neutral-900 px-6 text-xs font-semibold tracking-widest text-white uppercase transition-colors hover:bg-neutral-800 disabled:opacity-60"
                            >
                                {newsletterProcessing
                                    ? 'Subscribing...'
                                    : 'Subscribe'}
                            </button>
                        </form>
                    </div>
                </section>
            </div>
        </>
    );
}
