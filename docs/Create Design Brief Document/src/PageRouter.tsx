import React, { useState } from 'react';
import { HomePage } from './App';
import ProductDetailPage from './ProductDetailPage';
import CartPage from './CartPage';
import AuctionPage from './AuctionPage';
import CheckoutPage from './CheckoutPage';
import VendorStorePage from './VendorStorePage';

export default function PageRouter() {
  const [currentPage, setCurrentPage] = useState<'home' | 'product' | 'cart' | 'auction' | 'checkout' | 'vendor'>('home');

  // Navigation Bar
  const NavigationBar = () => (
    <div 
      className="fixed bottom-8 left-1/2 transform -translate-x-1/2 z-50 px-6 py-4 rounded-2xl flex items-center gap-3"
      style={{
        background: 'rgba(255, 255, 255, 0.85)',
        backdropFilter: 'blur(64px)',
        boxShadow: '0 8px 32px rgba(0, 0, 0, 0.15)',
        border: '1px solid rgba(255, 255, 255, 0.5)'
      }}
    >
      <span className="text-sm font-semibold text-gray-500 mr-2">Demo Pages:</span>
      {[
        { id: 'home', label: '🏠 Home', page: 'home' },
        { id: 'product', label: '📱 Product', page: 'product' },
        { id: 'cart', label: '🛒 Cart', page: 'cart' },
        { id: 'auction', label: '🔨 Auction', page: 'auction' },
        { id: 'checkout', label: '💳 Checkout', page: 'checkout' },
        { id: 'vendor', label: '💼 Vendor', page: 'vendor' }
      ].map((nav) => (
        <button
          key={nav.id}
          onClick={() => setCurrentPage(nav.page as any)}
          className="px-4 py-2 rounded-xl font-semibold text-sm transition-all hover:scale-105"
          style={{
            background: currentPage === nav.page
              ? 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
              : 'rgba(255, 255, 255, 0.5)',
            color: currentPage === nav.page ? 'white' : '#222222',
            boxShadow: currentPage === nav.page ? '0 4px 12px rgba(252, 184, 0, 0.3)' : 'none'
          }}
        >
          {nav.label}
        </button>
      ))}
    </div>
  );

  return (
    <>
      {currentPage === 'home' && <HomePage />}
      {currentPage === 'product' && <ProductDetailPage />}
      {currentPage === 'cart' && <CartPage />}
      {currentPage === 'auction' && <AuctionPage />}
      {currentPage === 'checkout' && <CheckoutPage />}
      {currentPage === 'vendor' && <VendorStorePage />}
      <NavigationBar />
    </>
  );
}