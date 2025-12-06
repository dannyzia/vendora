import React from 'react';
import { Star, MapPin, Phone, Mail, Store, Shield, TrendingUp, ShoppingCart, Heart } from 'lucide-react';

export default function VendorStorePage() {
  const products = [
    { id: 1, emoji: '📱', name: 'Smartphone Pro', price: 32999, rating: 4.8, reviews: 245 },
    { id: 2, emoji: '💻', name: 'Gaming Laptop', price: 89999, rating: 4.9, reviews: 128 },
    { id: 3, emoji: '🎧', name: 'Wireless Headphones', price: 1899, rating: 4.5, reviews: 456 },
    { id: 4, emoji: '⌚', name: 'Smart Watch', price: 3299, rating: 4.7, reviews: 189 },
    { id: 5, emoji: '📷', name: 'DSLR Camera', price: 45999, rating: 4.9, reviews: 98 },
    { id: 6, emoji: '🎮', name: 'Gaming Console', price: 38999, rating: 4.6, reviews: 234 }
  ];

  const reviews = [
    { user: 'Ahmed K.', rating: 5, comment: 'Excellent products and fast delivery!', date: '2 days ago' },
    { user: 'Fatima S.', rating: 5, comment: 'Very professional seller. Highly recommended!', date: '1 week ago' },
    { user: 'Rashed M.', rating: 4, comment: 'Good quality products. Will buy again.', date: '2 weeks ago' }
  ];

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
            bottom: '10%',
            background: 'radial-gradient(circle, #F14705, #FF8A65)',
            opacity: 0.25,
            filter: 'blur(100px)'
          }}
        />
      </div>

      <div className="relative max-w-7xl mx-auto px-4 py-8">
        {/* Vendor Header */}
        <div 
          className="rounded-3xl overflow-hidden mb-8"
          style={{
            background: 'rgba(255, 255, 255, 0.72)',
            backdropFilter: 'blur(64px)',
            boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
            border: '1px solid rgba(255, 255, 255, 0.5)',
            filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
          }}
        >
          {/* Cover Banner */}
          <div 
            className="h-48 relative"
            style={{
              background: 'radial-gradient(143.86% 887.35% at -10.97% -22.81%, #FCB800 0%, #F14705 100%)'
            }}
          >
            {/* Decorative circles */}
            <div 
              className="absolute rounded-full"
              style={{
                width: '200px',
                height: '200px',
                right: '-50px',
                top: '-50px',
                background: 'rgba(255, 255, 255, 0.15)',
                filter: 'blur(40px)'
              }}
            />
            <div 
              className="absolute rounded-full"
              style={{
                width: '150px',
                height: '150px',
                left: '20%',
                bottom: '-30px',
                background: 'rgba(255, 255, 255, 0.1)',
                filter: 'blur(50px)'
              }}
            />
          </div>

          {/* Vendor Info */}
          <div className="px-8 pb-8">
            <div className="flex items-end justify-between -mt-16">
              <div className="flex items-end gap-6">
                {/* Vendor Logo */}
                <div 
                  className="w-32 h-32 rounded-2xl flex items-center justify-center text-white relative"
                  style={{
                    background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F14705 100%)',
                    boxShadow: '0 8px 24px rgba(252, 184, 0, 0.4)',
                    border: '4px solid white'
                  }}
                >
                  <Store className="w-16 h-16" />
                  <div 
                    className="absolute -top-2 -right-2 w-10 h-10 bg-green-500 rounded-full flex items-center justify-center border-4 border-white"
                  >
                    <Shield className="w-5 h-5 text-white" />
                  </div>
                </div>

                {/* Vendor Details */}
                <div className="pb-4">
                  <div className="flex items-center gap-3 mb-2">
                    <h1 className="text-3xl font-bold" style={{ color: '#222222' }}>
                      TechMart Electronics
                    </h1>
                    <div 
                      className="px-3 py-1 rounded-full text-xs font-bold text-white"
                      style={{
                        background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #4CAF50 0%, #2E7D32 100%)'
                      }}
                    >
                      ✓ VERIFIED
                    </div>
                  </div>
                  <div className="flex items-center gap-6 text-sm mb-3">
                    <div className="flex items-center gap-2">
                      <Star className="w-5 h-5 fill-yellow-400 text-yellow-400" />
                      <span className="font-bold">4.8</span>
                      <span className="text-gray-500">(1,234 reviews)</span>
                    </div>
                    <div className="flex items-center gap-2">
                      <TrendingUp className="w-4 h-4" style={{ color: '#FCB800' }} />
                      <span className="font-semibold">98% Positive Feedback</span>
                    </div>
                  </div>
                  <div className="flex items-center gap-4 text-sm text-gray-600">
                    <div className="flex items-center gap-1">
                      <MapPin className="w-4 h-4" />
                      <span>Banani, Dhaka</span>
                    </div>
                    <div className="flex items-center gap-1">
                      <Store className="w-4 h-4" />
                      <span>2,456 Products</span>
                    </div>
                    <div className="flex items-center gap-1">
                      <Shield className="w-4 h-4" />
                      <span>Member since 2021</span>
                    </div>
                  </div>
                </div>
              </div>

              {/* Action Buttons */}
              <div className="flex gap-3 pb-4">
                <button 
                  className="px-6 py-3 rounded-xl font-bold transition-all hover:scale-105 flex items-center gap-2"
                  style={{
                    background: 'rgba(255, 255, 255, 0.65)',
                    backdropFilter: 'blur(20px)',
                    border: '1px solid rgba(0, 0, 0, 0.08)'
                  }}
                >
                  <Phone className="w-5 h-5" />
                  Contact
                </button>
                <button 
                  className="px-6 py-3 rounded-xl font-bold text-white transition-all hover:scale-105 flex items-center gap-2"
                  style={{
                    background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                    boxShadow: '0 4px 18px rgba(252, 184, 0, 0.35)'
                  }}
                >
                  <Heart className="w-5 h-5" />
                  Follow Store
                </button>
              </div>
            </div>
          </div>
        </div>

        {/* Stats */}
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
          {[
            { label: 'Total Sales', value: '15,678', icon: TrendingUp, color: '#4CAF50' },
            { label: 'Products', value: '2,456', icon: Store, color: '#FCB800' },
            { label: 'Followers', value: '8,945', icon: Heart, color: '#F14705' },
            { label: 'Rating', value: '4.8/5', icon: Star, color: '#FFC107' }
          ].map((stat, idx) => (
            <div 
              key={idx}
              className="rounded-2xl p-6 text-center"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '1px solid rgba(255, 255, 255, 0.5)',
                filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
              }}
            >
              <div 
                className="w-12 h-12 rounded-xl mx-auto mb-3 flex items-center justify-center"
                style={{
                  background: `${stat.color}20`
                }}
              >
                <stat.icon className="w-6 h-6" style={{ color: stat.color }} />
              </div>
              <div className="text-2xl font-bold mb-1" style={{ color: '#222222' }}>{stat.value}</div>
              <div className="text-sm text-gray-500">{stat.label}</div>
            </div>
          ))}
        </div>

        {/* Products */}
        <div 
          className="rounded-3xl p-8 mb-8"
          style={{
            background: 'rgba(255, 255, 255, 0.72)',
            backdropFilter: 'blur(64px)',
            boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
            border: '1px solid rgba(255, 255, 255, 0.5)',
            filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
          }}
        >
          <div className="flex items-center justify-between mb-6">
            <h2 className="text-2xl font-bold" style={{ color: '#222222' }}>Store Products</h2>
            <select 
              className="px-4 py-2 rounded-xl text-sm outline-none"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                border: '1px solid rgba(0, 0, 0, 0.08)',
                boxShadow: '0 2px 8px rgba(0, 0, 0, 0.05)'
              }}
            >
              <option>Best Selling</option>
              <option>Newest First</option>
              <option>Price: Low to High</option>
              <option>Price: High to Low</option>
            </select>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {products.map((product) => (
              <div 
                key={product.id}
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
                {/* Left: Product Image */}
                <div 
                  className="relative w-40 flex-shrink-0 flex items-center justify-center"
                  style={{ background: 'rgba(249, 249, 249, 0.5)' }}
                >
                  <div className="text-6xl">{product.emoji}</div>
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
                      {product.name}
                    </h3>
                    <div className="flex items-center gap-1">
                      <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
                      <span className="text-sm font-semibold">{product.rating}</span>
                      <span className="text-sm text-gray-500">({product.reviews})</span>
                    </div>
                  </div>

                  <div className="flex items-center justify-between">
                    <div className="font-bold text-xl" style={{ color: '#222222' }}>
                      ৳{product.price.toLocaleString()}
                    </div>
                    <button 
                      className="w-10 h-10 rounded-xl flex items-center justify-center transition-all hover:scale-105"
                      style={{
                        background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #222222 0%, #1A1A1A 100%)',
                        color: 'white',
                        boxShadow: '0 4px 12px rgba(34, 34, 34, 0.3)'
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

        {/* Reviews */}
        <div 
          className="rounded-3xl p-8"
          style={{
            background: 'rgba(255, 255, 255, 0.72)',
            backdropFilter: 'blur(64px)',
            boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
            border: '1px solid rgba(255, 255, 255, 0.5)',
            filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
          }}
        >
          <h2 className="text-2xl font-bold mb-6" style={{ color: '#222222' }}>Customer Reviews</h2>
          
          <div className="space-y-4">
            {reviews.map((review, idx) => (
              <div 
                key={idx}
                className="p-6 rounded-2xl"
                style={{
                  background: 'rgba(255, 255, 255, 0.5)',
                  backdropFilter: 'blur(20px)'
                }}
              >
                <div className="flex items-start justify-between mb-3">
                  <div>
                    <p className="font-bold mb-1">{review.user}</p>
                    <div className="flex items-center gap-1">
                      {[...Array(5)].map((_, i) => (
                        <Star 
                          key={i} 
                          className={`w-4 h-4 ${i < review.rating ? 'fill-yellow-400 text-yellow-400' : 'text-gray-300'}`} 
                        />
                      ))}
                    </div>
                  </div>
                  <span className="text-sm text-gray-500">{review.date}</span>
                </div>
                <p className="text-gray-700">{review.comment}</p>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
