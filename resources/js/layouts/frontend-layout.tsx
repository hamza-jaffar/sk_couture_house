import Footer from '@/components/frontend/footer';
import Navbar from '@/components/frontend/navbar';
import type { ReactNode } from 'react';

export default function FrontendLayout({ children }: { children: ReactNode }) {
    return (
        <div className="storefront min-h-screen bg-white text-neutral-900">
            <Navbar />
            {children}
            <Footer />
        </div>
    );
}
