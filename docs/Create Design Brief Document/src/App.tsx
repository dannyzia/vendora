import React, { useState } from 'react';
import { Search, ShoppingCart, User, Menu, X, ChevronDown, Heart, Star, Flame, Clock, Hammer, FileText, TrendingUp, Package, Zap, Tag, MapPin, Store, Phone, Mail, Facebook, Twitter, Instagram, Youtube, ChevronRight, Download, ArrowLeftRight } from 'lucide-react';
import ProductsSection from './ProductsSection';
import PageRouter from './PageRouter';

// Main App now shows PageRouter with all pages
export default function App() {
  return <PageRouter />;
}

// HomePage component (original App content)
export function HomePage() {
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  return (
    <div className="min-h-screen relative overflow-hidden" style={{ background: 'linear-gradient(175.87deg, #FFF8E1 -2.97%, #FCB800 96.63%)' }}>
      {/* Background Decorative Ellipses */}
      <div className="fixed inset-0 pointer-events-none overflow-hidden">
        <div 
          className="absolute rounded-full"
          style={{
            width: '420px',
            height: '420px',
            left: '10%',
            top: '5%',
            background: 'radial-gradient(circle, #FCB800, #FFE082)',
            opacity: 0.3,
            filter: 'blur(80px)'
          }}
        />
        <div 
          className="absolute rounded-full"
          style={{
            width: '420px',
            height: '420px',
            right: '5%',
            top: '30%',
            background: 'radial-gradient(circle, #F14705, #FF8A65)',
            opacity: 0.25,
            filter: 'blur(100px)'
          }}
        />
        <div 
          className="absolute rounded-full"
          style={{
            width: '380px',
            height: '380px',
            left: '50%',
            bottom: '10%',
            background: 'radial-gradient(circle, #FCB800, #FFF176)',
            opacity: 0.2,
            filter: 'blur(120px)'
          }}
        />
      </div>

      {/* Main Content Wrapper with Glassmorphism */}
      <div className="relative">
        {/* Top Bar */}
        <div 
          className="text-white text-sm"
          style={{
            background: 'rgba(34, 34, 34, 0.85)',
            backdropFilter: 'blur(62px)',
            boxShadow: '0 4px 18px rgba(0, 0, 0, 0.15)'
          }}
        >
          <div className="max-w-7xl mx-auto px-4 py-2 flex items-center justify-between">
            <div className="flex items-center gap-4">
              <span>Welcome to Vendora Bangladesh!</span>
              <a href="#" className="hover:text-yellow-400 transition-colors">Become a Vendor</a>
            </div>
            <div className="hidden md:flex items-center gap-4">
              <div className="flex items-center gap-2">
                <Phone className="w-4 h-4" />
                <span>+880 1234-567890</span>
              </div>
              <div className="flex items-center gap-2">
                <MapPin className="w-4 h-4" />
                <span>Track Order</span>
              </div>
            </div>
          </div>
        </div>

        {/* Main Header */}
        <header 
          className="sticky top-0 z-50"
          style={{
            background: 'rgba(255, 255, 255, 0.75)',
            backdropFilter: 'blur(154px)',
            boxShadow: '0 8px 32px rgba(0, 0, 0, 0.12)',
            borderBottom: '1px solid rgba(255, 255, 255, 0.18)'
          }}
        >
          <div className="max-w-7xl mx-auto px-4 py-4">
            <div className="flex items-center justify-between gap-4">
              {/* Logo */}
              <div className="flex items-center gap-2">
                <div 
                  className="w-12 h-12 rounded-xl flex items-center justify-center"
                  style={{
                    background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F14705 100%)',
                    boxShadow: '-5px 13px 30px rgba(241, 71, 5, 0.3)',
                    filter: 'drop-shadow(-4px 8px 24px rgba(252, 184, 0, 0.25))'
                  }}
                >
                  <Store className="w-7 h-7 text-white" />
                </div>
                <div>
                  <h1 className="text-2xl font-bold" style={{ color: '#222222' }}>Vendora</h1>
                  <p className="text-xs font-semibold" style={{ color: '#F14705' }}>Bangladesh</p>
                </div>
              </div>

              {/* Search Bar */}
              <div className="hidden md:flex flex-1 max-w-2xl">
                <div 
                  className="w-full flex rounded-xl overflow-hidden transition-all"
                  style={{
                    background: 'rgba(255, 255, 255, 0.65)',
                    backdropFilter: 'blur(62px)',
                    boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                    border: '1px solid rgba(255, 255, 255, 0.5)'
                  }}
                >
                  <select 
                    className="px-4 py-3 outline-none text-sm"
                    style={{
                      background: 'rgba(255, 255, 255, 0.3)',
                      backdropFilter: 'blur(20px)',
                      borderRight: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  >
                    <option>All Categories</option>
                    <option>Electronics</option>
                    <option>Fashion</option>
                    <option>Home & Kitchen</option>
                    <option>Books</option>
                  </select>
                  <input
                    type="text"
                    placeholder="Search for products..."
                    className="flex-1 px-4 py-3 outline-none bg-transparent"
                  />
                  <button 
                    className="px-6 text-white"
                    style={{ 
                      background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F14705 100%)'
                    }}
                  >
                    <Search className="w-5 h-5" />
                  </button>
                </div>
              </div>

              {/* Header Actions */}
              <div className="flex items-center gap-3">
                <button 
                  className="hidden md:flex flex-col items-center text-gray-700 hover:text-yellow-600 transition-colors"
                  style={{
                    padding: '8px',
                    borderRadius: '12px',
                    background: 'rgba(255, 255, 255, 0.45)',
                    backdropFilter: 'blur(20px)'
                  }}
                >
                  <Heart className="w-6 h-6" />
                  <span className="text-xs">Wishlist</span>
                </button>
                <button 
                  className="flex flex-col items-center text-gray-700 hover:text-yellow-600 relative transition-colors"
                  style={{
                    padding: '8px',
                    borderRadius: '12px',
                    background: 'rgba(255, 255, 255, 0.45)',
                    backdropFilter: 'blur(20px)'
                  }}
                >
                  <ShoppingCart className="w-6 h-6" />
                  <span className="text-xs">Cart</span>
                  <span 
                    className="absolute -top-1 -right-1 w-5 h-5 rounded-full text-xs flex items-center justify-center text-white font-bold" 
                    style={{ 
                      background: 'radial-gradient(118.75% 157.07% at 34.74% -18.75%, #F14705 0%, #D32F2F 100%)',
                      boxShadow: '-2px 4px 12px rgba(241, 71, 5, 0.4)'
                    }}
                  >
                    3
                  </span>
                </button>
                <button 
                  className="hidden md:flex flex-col items-center text-gray-700 hover:text-yellow-600 transition-colors"
                  style={{
                    padding: '8px',
                    borderRadius: '12px',
                    background: 'rgba(255, 255, 255, 0.45)',
                    backdropFilter: 'blur(20px)'
                  }}
                >
                  <User className="w-6 h-6" />
                  <span className="text-xs">Account</span>
                </button>
                <button className="md:hidden" onClick={() => setMobileMenuOpen(!mobileMenuOpen)}>
                  {mobileMenuOpen ? <X className="w-6 h-6" /> : <Menu className="w-6 h-6" />}
                </button>
              </div>
            </div>

            {/* Categories Navigation */}
            <div className="hidden md:flex items-center gap-6 mt-4 text-sm font-medium">
              <div className="relative group">
                <button 
                  className="flex items-center gap-2 px-4 py-2 rounded-xl text-white"
                  style={{ 
                    background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #2C2C2C 0%, #1A1A1A 100%)',
                    boxShadow: '-4px 8px 20px rgba(34, 34, 34, 0.3)'
                  }}
                >
                  <Menu className="w-4 h-4" />
                  <span>All Categories</span>
                  <ChevronDown className="w-4 h-4" />
                </button>
              </div>
              <a href="#" className="hover:text-yellow-600 transition-colors">Electronics</a>
              <a href="#" className="hover:text-yellow-600 transition-colors">Fashion</a>
              <a href="#" className="hover:text-yellow-600 transition-colors">Home & Kitchen</a>
              <a href="#" className="hover:text-yellow-600 transition-colors">Books</a>
              <a href="#" className="hover:text-yellow-600 transition-colors">Sports</a>
              
              {/* Highlighted Special Features */}
              <a 
                href="#" 
                className="flex items-center gap-1 px-3 py-2 rounded-xl text-white ml-auto"
                style={{ 
                  background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #F14705 0%, #D32F2F 100%)',
                  boxShadow: '0 4px 18px rgba(241, 71, 5, 0.35)',
                  filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
                }}
              >
                <Hammer className="w-4 h-4" />
                <span>Live Auctions</span>
                <span 
                  className="ml-1 px-2 py-0.5 rounded-full text-xs font-bold"
                  style={{
                    background: 'rgba(255, 255, 255, 0.25)',
                    backdropFilter: 'blur(10px)'
                  }}
                >
                  HOT
                </span>
              </a>
              <a 
                href="#" 
                className="flex items-center gap-1 px-3 py-2 rounded-xl"
                style={{ 
                  background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                  color: '#222222',
                  boxShadow: '0 4px 18px rgba(252, 184, 0, 0.35)'
                }}
              >
                <FileText className="w-4 h-4" />
                <span className="font-semibold">RFQ Platform</span>
              </a>
            </div>
          </div>
        </header>

        {/* Hero Section with Slider */}
        <section className="py-6">
          <div className="max-w-7xl mx-auto px-4">
            {/* AD SLOT A - Leaderboard (High Visibility - Above Hero) */}
            <div 
              className="rounded-2xl p-4 mb-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '2px dashed rgba(252, 184, 0, 0.4)'
              }}
            >
              <div className="text-center text-gray-400 py-6">
                <div className="text-sm font-semibold mb-2" style={{ color: '#FCB800' }}>📍 AD #1 - LEADERBOARD (High Visibility)</div>
                <div className="text-xs">970x90 or 728x90 (Responsive)</div>
                <div className="text-xs mt-1 text-gray-500">Above hero slider - Premium position</div>
              </div>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-12 gap-4">
              {/* Main Slider */}
              <div className="lg:col-span-9">
                <div 
                  className="rounded-3xl overflow-hidden relative h-96"
                  style={{
                    background: 'radial-gradient(143.86% 887.35% at -10.97% -22.81%, #FCB800 0%, #F14705 100%)',
                    boxShadow: '0 4px 18px rgba(240, 161, 180, 0.4)',
                    backdropFilter: 'blur(62px)',
                    filter: 'drop-shadow(-24px 14px 45px rgba(0, 0, 0, 0.13))'
                  }}
                >
                  {/* Decorative circles */}
                  <div 
                    className="absolute rounded-full"
                    style={{
                      width: '250px',
                      height: '250px',
                      right: '-50px',
                      top: '-50px',
                      background: 'rgba(255, 255, 255, 0.15)',
                      filter: 'blur(40px)'
                    }}
                  />
                  <div 
                    className="absolute rounded-full"
                    style={{
                      width: '200px',
                      height: '200px',
                      left: '-30px',
                      bottom: '-30px',
                      background: 'rgba(255, 255, 255, 0.1)',
                      filter: 'blur(50px)'
                    }}
                  />
                  
                  <div className="absolute inset-0 flex items-center">
                    <div className="px-12 text-white relative z-10">
                      <div 
                        className="inline-block px-3 py-1 rounded-full text-sm mb-4 font-semibold"
                        style={{
                          background: 'rgba(255, 255, 255, 0.25)',
                          backdropFilter: 'blur(20px)',
                          boxShadow: '0 2px 8px rgba(0, 0, 0, 0.1)'
                        }}
                      >
                        🔥 MEGA SALE - Up to 70% OFF
                      </div>
                      <h2 className="text-5xl font-bold mb-4">Summer Electronics<br />Collection 2025</h2>
                      <p className="text-xl mb-6 text-white/90">Discover amazing deals on latest gadgets</p>
                      <button 
                        className="px-8 py-3 rounded-xl font-bold transition-all hover:scale-105"
                        style={{
                          background: 'rgba(255, 255, 255, 0.95)',
                          color: '#222222',
                          boxShadow: '0 8px 24px rgba(255, 255, 255, 0.3)',
                          backdropFilter: 'blur(20px)'
                        }}
                      >
                        Shop Now →
                      </button>
                    </div>
                    <div className="absolute right-12 bottom-0 text-9xl opacity-20">📱</div>
                  </div>
                </div>
              </div>

              {/* Sidebar Banners */}
              <div className="lg:col-span-3 space-y-4">
                {/* AD SLOT 1 - Sidebar Top */}
                <div 
                  className="rounded-2xl p-6 h-44"
                  style={{
                    background: 'rgba(255, 255, 255, 0.72)',
                    backdropFilter: 'blur(64px)',
                    boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                    border: '2px dashed rgba(252, 184, 0, 0.3)'
                  }}
                >
                  <div className="text-center text-gray-400 flex flex-col items-center justify-center h-full">
                    <div className="text-sm font-semibold mb-2" style={{ color: '#FCB800' }}>📍 AD #2</div>
                    <div className="text-xs">300x250</div>
                    <div className="text-xs mt-1">Hero Sidebar</div>
                  </div>
                </div>

                {/* AD SLOT 2 - Sidebar Bottom */}
                <div 
                  className="rounded-2xl p-6 h-44"
                  style={{
                    background: 'rgba(255, 255, 255, 0.72)',
                    backdropFilter: 'blur(64px)',
                    boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                    border: '2px dashed rgba(241, 71, 5, 0.3)'
                  }}
                >
                  <div className="text-center text-gray-400 flex flex-col items-center justify-center h-full">
                    <div className="text-sm font-semibold mb-2" style={{ color: '#F14705' }}>📍 AD #3</div>
                    <div className="text-xs">300x250</div>
                    <div className="text-xs mt-1">Hero Sidebar</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        {/* Features Bar */}
        <section className="py-6">
          <div className="max-w-7xl mx-auto px-4">
            <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
              {[
                { icon: Package, title: 'Free Delivery', desc: 'For orders over ৳500', color: '#FCB800' },
                { icon: Zap, title: 'Flash Deals', desc: 'Daily special offers', color: '#F14705' },
                { icon: Store, title: '1000+ Vendors', desc: 'Trusted sellers', color: '#222222' },
                { icon: Star, title: 'Best Quality', desc: 'Verified products', color: '#FCB800' }
              ].map((feature, idx) => (
                <div 
                  key={idx}
                  className="flex items-center gap-3 p-4 rounded-2xl transition-all hover:scale-105"
                  style={{
                    background: 'rgba(255, 255, 255, 0.65)',
                    backdropFilter: 'blur(62px)',
                    boxShadow: '0 4px 18px rgba(0, 0, 0, 0.06)',
                    border: '1px solid rgba(255, 255, 255, 0.5)'
                  }}
                >
                  <div 
                    className="w-12 h-12 rounded-xl flex items-center justify-center"
                    style={{ 
                      background: `radial-gradient(117.97% 117.97% at 0% -9.38%, ${feature.color} 0%, ${feature.color}CC 100%)`,
                      boxShadow: `0 4px 12px ${feature.color}40`
                    }}
                  >
                    <feature.icon className="w-6 h-6 text-white" />
                  </div>
                  <div>
                    <p className="font-semibold text-sm">{feature.title}</p>
                    <p className="text-xs text-gray-500">{feature.desc}</p>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </section>

        {/* AD SLOT 3 - Leaderboard */}
        <section className="py-4">
          <div className="max-w-7xl mx-auto px-4">
            <div 
              className="rounded-2xl p-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '2px dashed rgba(252, 184, 0, 0.3)'
              }}
            >
              <div className="text-center text-gray-400 py-8">
                <div className="text-sm font-semibold mb-2" style={{ color: '#FCB800' }}>📍 AD #4 - LEADERBOARD</div>
                <div className="text-xs">728x90 or 970x90 (Responsive)</div>
              </div>
            </div>
          </div>
        </section>

        {/* AD SLOT B - Leaderboard (Visual Break - Between Sections) */}
        <section className="py-4">
          <div className="max-w-7xl mx-auto px-4">
            <div 
              className="rounded-2xl p-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '2px dashed rgba(241, 71, 5, 0.4)'
              }}
            >
              <div className="text-center text-gray-400 py-6">
                <div className="text-sm font-semibold mb-2" style={{ color: '#F14705' }}>📍 AD #5 - LEADERBOARD</div>
                <div className="text-xs">970x90 or 728x90 (Responsive)</div>
                <div className="text-xs mt-1 text-gray-500">Visual Break</div>
              </div>
            </div>
          </div>
        </section>

        {/* Deal of the Day */}
        <section className="py-8">
          <div className="max-w-7xl mx-auto px-4">
            <div className="flex items-center justify-between mb-6">
              <div className="flex items-center gap-3">
                <Flame className="w-8 h-8" style={{ color: '#F14705' }} />
                <h2 className="text-3xl font-bold" style={{ color: '#222222' }}>Deal of the Day</h2>
              </div>
              <div 
                className="flex items-center gap-2 px-4 py-2 rounded-xl"
                style={{ 
                  background: 'radial-gradient(143.86% 887.35% at -10.97% -22.81%, #FEB4C5 0%, #FFE5E5 100%)',
                  boxShadow: '0 4px 18px rgba(241, 71, 5, 0.15)',
                  backdropFilter: 'blur(20px)'
                }}
              >
                <Clock className="w-5 h-5" style={{ color: '#F14705' }} />
                <span className="font-bold" style={{ color: '#F14705' }}>18:24:36</span>
                <span className="text-sm text-gray-600">remaining</span>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
              {[1, 2, 3, 4, 5, 6].map((item) => (
                <div 
                  key={item}
                  className="rounded-2xl overflow-hidden hover:shadow-xl transition-all group flex"
                  style={{ 
                    height: '160px',
                    background: 'rgba(255, 255, 255, 0.72)',
                    backdropFilter: 'blur(64px)',
                    boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                    border: '1px solid rgba(255, 255, 255, 0.5)',
                    filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
                  }}
                >
                  {/* Left: Product Image - 160x160 */}
                  <div 
                    className="relative w-40 flex-shrink-0 flex items-center justify-center"
                    style={{
                      background: 'rgba(249, 249, 249, 0.5)'
                    }}
                  >
                    <div className="text-6xl">
                      {item === 1 ? '📱' : item === 2 ? '🎧' : item === 3 ? '⌚' : item === 4 ? '💻' : item === 5 ? '📷' : '🎮'}
                    </div>
                    
                    {/* Discount Badge */}
                    <div 
                      className="absolute top-2 left-2 px-2 py-1 text-white text-xs font-bold rounded"
                      style={{
                        background: 'radial-gradient(118.75% 157.07% at 34.74% -18.75%, #F14705 0%, #D32F2F 100%)',
                        boxShadow: '-2px 4px 12px rgba(241, 71, 5, 0.3)'
                      }}
                    >
                      -{20 + item * 5}%
                    </div>
                    
                    {/* Wishlist Button */}
                    <button 
                      className="absolute top-2 right-2 w-7 h-7 rounded-full flex items-center justify-center shadow-md opacity-0 group-hover:opacity-100 transition-opacity"
                      style={{
                        background: 'rgba(255, 255, 255, 0.9)',
                        backdropFilter: 'blur(20px)'
                      }}
                    >
                      <Heart className="w-3.5 h-3.5" />
                    </button>
                  </div>

                  {/* Right: Product Info */}
                  <div className="flex-1 p-4 flex flex-col justify-between">
                    <div>
                      <h3 className="font-bold mb-2 line-clamp-2" style={{ fontSize: '15px', color: '#222222' }}>
                        Deal Product Name {item}
                      </h3>
                      
                      {/* Rating */}
                      <div className="flex items-center gap-1">
                        <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
                        <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
                        <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
                        <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
                        <Star className="w-3.5 h-3.5 text-gray-300" />
                        <span className="text-sm text-gray-500 ml-1">45</span>
                      </div>
                    </div>

                    {/* Bottom: Price & Button */}
                    <div className="flex items-center justify-between">
                      <div className="font-bold text-xl" style={{ color: '#F14705' }}>
                        ৳{(1200 + item * 100).toLocaleString()}
                      </div>
                      
                      <button 
                        className="w-10 h-10 rounded-xl font-bold text-sm transition-all hover:shadow-lg flex items-center justify-center"
                        style={{ 
                          background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                          color: '#222222',
                          boxShadow: '0 4px 12px rgba(252, 184, 0, 0.3)'
                        }}
                      >
                        <ShoppingCart className="w-5 h-5" />
                      </button>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </section>

        {/* AD SLOT 4 - Content Banner */}
        <section className="py-4">
          <div className="max-w-7xl mx-auto px-4">
            <div 
              className="rounded-2xl p-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '2px dashed rgba(241, 71, 5, 0.3)'
              }}
            >
              <div className="text-center text-gray-400 py-6">
                <div className="text-sm font-semibold mb-2" style={{ color: '#F14705' }}>📍 AD #6</div>
                <div className="text-xs">728x90 or Full Width (Responsive)</div>
              </div>
            </div>
          </div>
        </section>

        {/* Featured Categories */}
        <section className="py-8">
          <div className="max-w-7xl mx-auto px-4">
            <h2 className="text-3xl font-bold mb-6" style={{ color: '#222222' }}>Shop by Category</h2>
            <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-8 gap-4">
              {[
                { icon: '📱', name: 'Electronics', count: '2.5k', gradient: 'radial-gradient(128.32% 128.32% at -0.65% -8.96%, #80E0FF 0%, #2F5DFD 100%)' },
                { icon: '👗', name: 'Fashion', count: '3.2k', gradient: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FFF282 0%, #FC7E24 100%)' },
                { icon: '🏠', name: 'Home', count: '1.8k', gradient: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #E9FFAC 0%, #6B8FE9 100%)' },
                { icon: '📚', name: 'Books', count: '950', gradient: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FFE270 0%, #3BF759 100%)' },
                { icon: '⚽', name: 'Sports', count: '1.2k', gradient: 'radial-gradient(143.86% 887.35% at -10.97% -22.81%, #FEB4C5 0%, #DB869A 100%)' },
                { icon: '🎮', name: 'Gaming', count: '890', gradient: 'radial-gradient(143.86% 887.35% at -10.97% -22.81%, #9B9CF8 0%, #8082ED 100%)' },
                { icon: '💄', name: 'Beauty', count: '1.5k', gradient: 'radial-gradient(128.32% 128.32% at -0.65% -8.96%, #FF9ECD 0%, #E91E63 100%)' },
                { icon: '🎯', name: 'Toys', count: '720', gradient: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F14705 100%)' }
              ].map((cat, idx) => (
                <div 
                  key={idx}
                  className="rounded-2xl p-4 text-center hover:shadow-lg transition-all cursor-pointer group hover:scale-105"
                  style={{
                    background: 'rgba(255, 255, 255, 0.65)',
                    backdropFilter: 'blur(62px)',
                    boxShadow: '0 4px 18px rgba(0, 0, 0, 0.06)',
                    border: '1px solid rgba(255, 255, 255, 0.5)'
                  }}
                >
                  <div 
                    className="w-16 h-16 rounded-2xl mx-auto mb-3 flex items-center justify-center text-3xl group-hover:scale-110 transition-transform"
                    style={{
                      background: cat.gradient,
                      boxShadow: '0 4px 12px rgba(0, 0, 0, 0.15)',
                      backdropFilter: 'blur(36px)'
                    }}
                  >
                    {cat.icon}
                  </div>
                  <h3 className="font-semibold text-sm mb-1">{cat.name}</h3>
                  <p className="text-xs text-gray-500">{cat.count} items</p>
                </div>
              ))}
            </div>
          </div>
        </section>

        {/* AD SLOT - Billboard (970x250 - High Impact) */}
        <section className="py-4">
          <div className="max-w-7xl mx-auto px-4">
            <div 
              className="rounded-2xl p-8"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '2px dashed rgba(252, 184, 0, 0.5)'
              }}
            >
              <div className="text-center text-gray-400 py-12">
                <div className="text-lg font-semibold mb-3" style={{ color: '#FCB800' }}>📍 AD #7 - BILLBOARD (High Impact)</div>
                <div className="text-sm mb-2">970x250 Large Rectangle</div>
                <div className="text-xs text-gray-500">Between major sections - Premium position</div>
              </div>
            </div>
          </div>
        </section>

        {/* Products Grid - Full Width with Integrated Ads */}
        <ProductsSection />

        {/* AD SLOT 14 - Bottom Leaderboard */}
        <section className="py-4">
          <div className="max-w-7xl mx-auto px-4">
            <div 
              className="rounded-2xl p-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '2px dashed rgba(241, 71, 5, 0.3)'
              }}
            >
              <div className="text-center text-gray-400 py-8">
                <div className="text-sm font-semibold mb-2" style={{ color: '#F14705' }}>📍 AD #14 - LEADERBOARD</div>
                <div className="text-xs">728x90 or 970x90 (Responsive)</div>
                <div className="text-xs mt-1 text-gray-500">Bottom position</div>
              </div>
            </div>
          </div>
        </section>

        {/* AD SLOT 15 - Leaderboard (Footer Position - Above Newsletter) */}
        <section className="py-4">
          <div className="max-w-7xl mx-auto px-4">
            <div 
              className="rounded-2xl p-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '2px dashed rgba(252, 184, 0, 0.4)'
              }}
            >
              <div className="text-center text-gray-400 py-6">
                <div className="text-sm font-semibold mb-2" style={{ color: '#FCB800' }}>📍 AD #15 - LEADERBOARD</div>
                <div className="text-xs">970x90 or 728x90 (Responsive)</div>
                <div className="text-xs mt-1 text-gray-500">Above newsletter</div>
              </div>
            </div>
          </div>
        </section>

        {/* Newsletter Section */}
        <section 
          className="py-12"
          style={{ 
            background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #2C2C2C 0%, #1A1A1A 100%)',
            boxShadow: '0 -8px 32px rgba(0, 0, 0, 0.15)'
          }}
        >
          <div className="max-w-7xl mx-auto px-4">
            <div className="text-center mb-8">
              <h2 className="text-3xl font-bold text-white mb-3">Subscribe to Our Newsletter</h2>
              <p className="text-gray-300">Get latest deals, exclusive offers & updates</p>
            </div>
            <div className="max-w-2xl mx-auto flex gap-3">
              <input
                type="email"
                placeholder="Enter your email address"
                className="flex-1 px-6 py-4 rounded-xl outline-none"
                style={{
                  background: 'rgba(255, 255, 255, 0.15)',
                  backdropFilter: 'blur(20px)',
                  border: '1px solid rgba(255, 255, 255, 0.1)',
                  color: 'white'
                }}
              />
              <button 
                className="px-8 py-4 rounded-xl font-bold"
                style={{ 
                  background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                  color: '#222222',
                  boxShadow: '0 4px 18px rgba(252, 184, 0, 0.4)'
                }}
              >
                Subscribe
              </button>
            </div>
            <div className="flex items-center justify-center gap-4 mt-8">
              <p className="text-gray-300 text-sm">Download our app:</p>
              <button 
                className="flex items-center gap-2 px-4 py-2 rounded-lg text-white hover:scale-105 transition-all"
                style={{
                  background: 'rgba(255, 255, 255, 0.1)',
                  backdropFilter: 'blur(20px)',
                  border: '1px solid rgba(255, 255, 255, 0.1)'
                }}
              >
                <Download className="w-5 h-5" />
                <span className="text-sm">Play Store</span>
              </button>
              <button 
                className="flex items-center gap-2 px-4 py-2 rounded-lg text-white hover:scale-105 transition-all"
                style={{
                  background: 'rgba(255, 255, 255, 0.1)',
                  backdropFilter: 'blur(20px)',
                  border: '1px solid rgba(255, 255, 255, 0.1)'
                }}
              >
                <Download className="w-5 h-5" />
                <span className="text-sm">App Store</span>
              </button>
            </div>
          </div>
        </section>

        {/* Footer */}
        <footer 
          className="text-gray-300 py-12"
          style={{
            background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #1F1F1F 0%, #0A0A0A 100%)'
          }}
        >
          <div className="max-w-7xl mx-auto px-4">
            <div className="grid grid-cols-1 md:grid-cols-4 gap-8 mb-8">
              <div>
                <div className="flex items-center gap-2 mb-4">
                  <div 
                    className="w-10 h-10 rounded-lg flex items-center justify-center"
                    style={{ 
                      background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F14705 100%)',
                      boxShadow: '-4px 8px 20px rgba(252, 184, 0, 0.3)'
                    }}
                  >
                    <Store className="w-6 h-6 text-white" />
                  </div>
                  <div>
                    <h3 className="text-white font-bold text-lg">Vendora</h3>
                    <p className="text-xs" style={{ color: '#F14705' }}>Bangladesh</p>
                  </div>
                </div>
                <p className="text-sm mb-4">Your trusted multivendor marketplace with auctions & RFQ platform.</p>
                <div className="flex gap-3">
                  {[Facebook, Twitter, Instagram, Youtube].map((Icon, idx) => (
                    <a 
                      key={idx}
                      href="#" 
                      className="w-8 h-8 rounded-full flex items-center justify-center hover:scale-110 transition-all"
                      style={{
                        background: 'rgba(255, 255, 255, 0.1)',
                        backdropFilter: 'blur(20px)'
                      }}
                    >
                      <Icon className="w-4 h-4" />
                    </a>
                  ))}
                </div>
              </div>

              <div>
                <h4 className="text-white font-semibold mb-4">Quick Links</h4>
                <ul className="space-y-2 text-sm">
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">About Us</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Contact Us</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Careers</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Blog</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Become a Vendor</a></li>
                </ul>
              </div>

              <div>
                <h4 className="text-white font-semibold mb-4">Customer Care</h4>
                <ul className="space-y-2 text-sm">
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Help Center</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">How to Buy</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Track Order</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Returns & Refunds</a></li>
                  <li><a href="#" className="hover:text-yellow-400 transition-colors">Shipping Info</a></li>
                </ul>
              </div>

              <div>
                <h4 className="text-white font-semibold mb-4">Contact Info</h4>
                <ul className="space-y-3 text-sm">
                  <li className="flex items-start gap-2">
                    <MapPin className="w-4 h-4 mt-1" />
                    <span>Banani, Dhaka-1213<br />Bangladesh</span>
                  </li>
                  <li className="flex items-center gap-2">
                    <Phone className="w-4 h-4" />
                    <span>+880 1234-567890</span>
                  </li>
                  <li className="flex items-center gap-2">
                    <Mail className="w-4 h-4" />
                    <span>support@vendora.bd</span>
                  </li>
                </ul>
              </div>
            </div>

            <div 
              className="pt-8"
              style={{
                borderTop: '1px solid rgba(255, 255, 255, 0.1)'
              }}
            >
              <div className="flex flex-col md:flex-row items-center justify-between gap-4">
                <p className="text-sm">© 2025 Vendora Bangladesh. All rights reserved.</p>
                <div className="flex gap-4 text-sm">
                  <a href="#" className="hover:text-yellow-400 transition-colors">Privacy Policy</a>
                  <a href="#" className="hover:text-yellow-400 transition-colors">Terms & Conditions</a>
                  <a href="#" className="hover:text-yellow-400 transition-colors">Cookie Policy</a>
                </div>
              </div>
            </div>
          </div>
        </footer>
      </div>
    </div>
  );
}