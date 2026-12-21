export type PlatformSettings = {
    general: {
        name: string;
        tagline: string;
        description: string;
        shipping_and_return: string;
        website_url: string;
        timezone: string;
        currency: string;
        currency_icon: string;
        logo_path: string | null;
        favicon_path: string | null;
        logo_url: string | null;
        favicon_url: string | null;
    };
    contact: {
        email: string;
        order_notification_email: string;
        phone: string;
        alternate_phone: string;
        whatsapp_number: string;
        address: string;
        address_line_2: string;
        city: string;
        region: string;
        postal_code: string;
        country: string;
        business_hours: string;
    };
    social: {
        facebook: string;
        instagram: string;
        tiktok: string;
        youtube: string;
        pinterest: string;
        linkedin: string;
        x: string;
    };
    mail: {
        host: string;
        port: number;
        encryption: 'tls' | 'ssl' | 'none';
        username: string;
        from_address: string;
        from_name: string;
        has_password: boolean;
    };
    payments: {
        cod_upfront_percentage: number;
        cod_payment_message: string;
    };
    seo: {
        meta_title_template: string;
        meta_description: string;
        meta_keywords?: string;
        og_title: string;
        og_description: string;
        og_image_path: string | null;
        og_image_url: string | null;
        canonical_url: string;
        robots: string;
        google_analytics_id: string;
        home_title?: string;
        home_description?: string;
        home_keywords?: string;
        collections_title?: string;
        collections_description?: string;
        collections_keywords?: string;
        cart_title?: string;
        cart_description?: string;
        checkout_title?: string;
        checkout_description?: string;
    };
    variants: ProductVariant[];
    storefront: {
        hero_badge?: string;
        featured_badge?: string;
        featured_title?: string;
        featured_subtitle?: string;
        featured_cta_label?: string;
        collections_title?: string;
        collections_subtitle?: string;
        new_arrivals_title?: string;
        new_arrivals_subtitle?: string;
        promise_1_icon?: string;
        promise_1_title?: string;
        promise_1_desc?: string;
        promise_2_icon?: string;
        promise_2_title?: string;
        promise_2_desc?: string;
        promise_3_icon?: string;
        promise_3_title?: string;
        promise_3_desc?: string;
        promise_4_icon?: string;
        promise_4_title?: string;
        promise_4_desc?: string;
        newsletter_title?: string;
        newsletter_desc?: string;
        footer_about?: string;
        footer_copyright?: string;
    };
};

export type ProductVariant = {
    id?: string;
    name: string;
    values: string[];
};
