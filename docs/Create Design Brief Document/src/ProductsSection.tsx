import React from 'react';
import { Star, Heart, Shuffle, Eye, ShoppingCart, Hammer, FileText } from 'lucide-react';

export default function ProductsSection() {
  const renderProductCard = (productIdx: number) => {
    const isAuction = productIdx === 2 || productIdx === 7 || productIdx === 10;
    const isRFQ = productIdx === 4 || productIdx === 9 || productIdx === 13;
    const emojis = ['📱', '💻', '🎧', '⌚', '📷', '🎮', '👗', '👟', '🎒', '📚', '⚽', '🏀', '🎾', '🏈', '⚾', '🎨', '🎭', '🎪', '🎬', '🎸', '💼', '🎓', '🔧', '🔬', '🎤', '🎹', '📹', '🎺'];
    const discount = 25 + (productIdx * 5);
    const originalPrice = 2000 + (productIdx * 100);
    const currentPrice = Math.floor(originalPrice * (1 - discount / 100));
    
    return (
      <div 
        key={productIdx}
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
          <div className="text-6xl">{emojis[productIdx] || '📦'}</div>
          
          {/* Discount Badge */}
          {!isAuction && !isRFQ && (
            <div 
              className="absolute top-2 left-2 px-2 py-1 text-white text-xs font-bold rounded"
              style={{
                background: 'radial-gradient(118.75% 157.07% at 34.74% -18.75%, #F14705 0%, #D32F2F 100%)',
                boxShadow: '-2px 4px 12px rgba(241, 71, 5, 0.3)'
              }}
            >
              -{discount}%
            </div>
          )}
          
          {/* Auction Badge */}
          {isAuction && (
            <div 
              className="absolute top-2 left-2 px-2 py-1 rounded text-xs font-bold text-white flex items-center gap-1"
              style={{ 
                background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #F14705 0%, #D32F2F 100%)',
                boxShadow: '0 4px 12px rgba(241, 71, 5, 0.35)'
              }}
            >
              <Hammer className="w-3 h-3" />
              LIVE
            </div>
          )}
          
          {/* RFQ Badge */}
          {isRFQ && (
            <div 
              className="absolute top-2 left-2 px-2 py-1 rounded text-xs font-bold flex items-center gap-1"
              style={{ 
                background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                color: '#222222',
                boxShadow: '0 4px 12px rgba(252, 184, 0, 0.35)'
              }}
            >
              <FileText className="w-3 h-3" />
              RFQ
            </div>
          )}
          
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
              {isAuction ? `Auction Item - Premium Product ${productIdx + 1}` : isRFQ ? `Bulk Order Available - Product ${productIdx + 1}` : `Product Name ${productIdx + 1}`}
            </h3>
            
            {/* Rating */}
            <div className="flex items-center gap-1">
              <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
              <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
              <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
              <Star className="w-3.5 h-3.5 fill-yellow-400 text-yellow-400" />
              <Star className="w-3.5 h-3.5 text-gray-300" />
              <span className="text-sm text-gray-500 ml-1">128</span>
            </div>
          </div>

          {/* Bottom: Price & Button */}
          <div className="flex items-center justify-between">
            <div className="font-bold text-xl" style={{ color: '#222222' }}>
              ৳{currentPrice.toLocaleString()}
            </div>
            
            <button 
              className="w-10 h-10 rounded-xl font-bold text-sm transition-all hover:shadow-lg flex items-center justify-center hover:scale-105"
              style={{ 
                background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #222222 0%, #1A1A1A 100%)',
                color: 'white',
                boxShadow: '0 4px 12px rgba(34, 34, 34, 0.3)'
              }}
            >
              {isAuction ? <Hammer className="w-5 h-5" /> : isRFQ ? <FileText className="w-5 h-5" /> : <ShoppingCart className="w-5 h-5" />}
            </button>
          </div>
        </div>
      </div>
    );
  };

  const renderAdCard = (adNumber: number) => {
    const isOrange = adNumber % 2 === 0;
    
    return (
      <div 
        key={`ad-${adNumber}`}
        className="rounded-2xl overflow-hidden flex"
        style={{ 
          height: '160px',
          background: isOrange ? 'rgba(255, 245, 235, 0.72)' : 'rgba(255, 251, 235, 0.72)',
          backdropFilter: 'blur(64px)',
          boxShadow: '0 4px 18px rgba(0, 0, 0, 0.06)',
          border: isOrange ? '2px dashed rgba(241, 71, 5, 0.3)' : '2px dashed rgba(252, 184, 0, 0.3)'
        }}
      >
        {/* Left: Ad Visual - 160x160 */}
        <div 
          className="w-40 flex-shrink-0 flex items-center justify-center"
          style={{ 
            background: isOrange ? 'rgba(241, 71, 5, 0.08)' : 'rgba(252, 184, 0, 0.08)'
          }}
        >
          <div className="text-center text-gray-400">
            <div className="text-4xl mb-2">📢</div>
            <div className="text-xs font-semibold" style={{ color: isOrange ? '#F14705' : '#FCB800' }}>300x250</div>
          </div>
        </div>

        {/* Right: Ad Info */}
        <div className="flex-1 p-4 flex flex-col justify-center items-center text-center">
          <div className="text-lg font-bold mb-1" style={{ color: isOrange ? '#F14705' : '#FCB800' }}>
            📍 AD #{adNumber}
          </div>
          <div className="text-sm text-gray-500 mb-2">Google Ads - Native Format</div>
          <div className="text-xs text-gray-400">Blends with products</div>
        </div>
      </div>
    );
  };

  return (
    <section className="py-8">
      <div className="max-w-7xl mx-auto px-4">
        {/* Top Vendors + Recent Products Section */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
          {/* Top Vendors - 1 column */}
          <div 
            className="rounded-2xl p-6"
            style={{
              background: 'rgba(255, 255, 255, 0.72)',
              backdropFilter: 'blur(64px)',
              boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
              border: '1px solid rgba(255, 255, 255, 0.5)',
              filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
            }}
          >
            <h3 className="font-bold mb-4 text-lg" style={{ color: '#222222' }}>Top Vendors</h3>
            <div className="space-y-3">
              {[1, 2, 3, 4, 5].map((v) => (
                <div key={v} className="flex items-center gap-3">
                  <div 
                    className="w-10 h-10 rounded-full flex items-center justify-center text-white font-bold"
                    style={{
                      background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F14705 100%)',
                      boxShadow: '0 4px 12px rgba(252, 184, 0, 0.3)'
                    }}
                  >
                    {v}
                  </div>
                  <div className="flex-1">
                    <p className="text-sm font-medium">Vendor Store {v}</p>
                    <div className="flex items-center gap-1">
                      <Star className="w-3 h-3 fill-yellow-400 text-yellow-400" />
                      <span className="text-xs text-gray-500">4.{5 + v}</span>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </div>
          
          {/* Recent Products Section - 2 columns */}
          <div 
            className="lg:col-span-2 rounded-2xl p-6"
            style={{
              background: 'rgba(255, 255, 255, 0.72)',
              backdropFilter: 'blur(64px)',
              boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
              border: '1px solid rgba(255, 255, 255, 0.5)',
              filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
            }}
          >
            <h3 className="text-xl font-bold mb-4" style={{ color: '#222222' }}>Recent Products</h3>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {[28, 29, 30, 31].map((idx) => {
                const emojis = ['🎮', '📱', '💻', '⌚'];
                const prices = [1899, 2499, 3299, 1599];
                return (
                  <div 
                    key={idx}
                    className="rounded-2xl overflow-hidden hover:shadow-xl transition-all group flex"
                    style={{ 
                      height: '120px',
                      background: 'rgba(255, 255, 255, 0.65)',
                      backdropFilter: 'blur(32px)',
                      boxShadow: '0 2px 12px rgba(0, 0, 0, 0.05)',
                      border: '1px solid rgba(255, 255, 255, 0.3)'
                    }}
                  >
                    {/* Left: Product Image - 120x120 */}
                    <div 
                      className="relative w-30 flex-shrink-0 flex items-center justify-center"
                      style={{
                        background: 'rgba(249, 249, 249, 0.3)',
                        width: '120px'
                      }}
                    >
                      <div className="text-5xl">{emojis[idx - 28]}</div>
                      
                      {/* Wishlist Button */}
                      <button 
                        className="absolute top-1.5 right-1.5 w-6 h-6 rounded-full flex items-center justify-center shadow-md opacity-0 group-hover:opacity-100 transition-opacity"
                        style={{
                          background: 'rgba(255, 255, 255, 0.9)',
                          backdropFilter: 'blur(20px)'
                        }}
                      >
                        <Heart className="w-3 h-3" />
                      </button>
                    </div>

                    {/* Right: Product Info */}
                    <div className="flex-1 p-3 flex flex-col justify-between">
                      <div>
                        <h4 className="font-bold mb-1 line-clamp-1" style={{ fontSize: '13px', color: '#222222' }}>
                          Recent Product {idx + 1}
                        </h4>
                        
                        {/* Rating */}
                        <div className="flex items-center gap-1">
                          <Star className="w-3 h-3 fill-yellow-400 text-yellow-400" />
                          <Star className="w-3 h-3 fill-yellow-400 text-yellow-400" />
                          <Star className="w-3 h-3 fill-yellow-400 text-yellow-400" />
                          <Star className="w-3 h-3 fill-yellow-400 text-yellow-400" />
                          <Star className="w-3 h-3 text-gray-300" />
                          <span className="text-xs text-gray-500 ml-1">89</span>
                        </div>
                      </div>

                      {/* Bottom: Price & Button */}
                      <div className="flex items-center justify-between">
                        <div className="font-bold text-lg" style={{ color: '#222222' }}>
                          ৳{prices[idx - 28].toLocaleString()}
                        </div>
                        
                        <button 
                          className="w-8 h-8 rounded-lg font-bold text-sm transition-all hover:shadow-lg flex items-center justify-center hover:scale-105"
                          style={{ 
                            background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #222222 0%, #1A1A1A 100%)',
                            color: 'white',
                            boxShadow: '0 2px 8px rgba(34, 34, 34, 0.2)'
                          }}
                        >
                          <ShoppingCart className="w-4 h-4" />
                        </button>
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        </div>

        {/* Section Header */}
        <div className="flex items-center justify-between mb-6">
          <h2 className="text-2xl font-bold" style={{ color: '#222222' }}>Featured Products</h2>
          <select 
            className="px-4 py-2 rounded-xl text-sm outline-none"
            style={{
              background: 'rgba(255, 255, 255, 0.72)',
              backdropFilter: 'blur(64px)',
              border: '1px solid rgba(0, 0, 0, 0.08)',
              boxShadow: '0 2px 8px rgba(0, 0, 0, 0.05)'
            }}
          >
            <option>Default Sorting</option>
            <option>Price: Low to High</option>
            <option>Price: High to Low</option>
            <option>Newest</option>
          </select>
        </div>

        {/* Products Grid - 3 Columns with Integrated Ads */}
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {/* Row 1 */}
          {renderProductCard(0)}
          {renderProductCard(1)}
          {renderProductCard(2)}
          
          {/* Row 2 */}
          {renderProductCard(3)}
          {renderAdCard(8)}
          {renderProductCard(4)}
          
          {/* Row 3 */}
          {renderProductCard(5)}
          {renderProductCard(6)}
          {renderAdCard(9)}
          
          {/* Row 4 */}
          {renderProductCard(7)}
          {renderProductCard(8)}
          {renderProductCard(9)}
          
          {/* Row 5 */}
          {renderAdCard(10)}
          {renderProductCard(10)}
          {renderProductCard(11)}
          
          {/* Row 6 */}
          {renderProductCard(12)}
          {renderAdCard(11)}
          {renderProductCard(13)}
          
          {/* Row 7 */}
          {renderProductCard(14)}
          {renderProductCard(15)}
          {renderProductCard(16)}
          
          {/* Row 8 */}
          {renderProductCard(17)}
          {renderAdCard(12)}
          {renderProductCard(18)}
          
          {/* Row 9 */}
          {renderAdCard(13)}
          {renderProductCard(19)}
          {renderProductCard(20)}
          
          {/* Row 10 */}
          {renderProductCard(21)}
          {renderProductCard(22)}
          {renderAdCard(14)}
          
          {/* Row 11 */}
          {renderProductCard(23)}
          {renderProductCard(24)}
          {renderProductCard(25)}
          
          {/* Row 12 */}
          {renderProductCard(26)}
          {renderAdCard(15)}
          {renderProductCard(27)}
        </div>

        {/* Load More */}
        <div className="text-center mt-8">
          <button 
            className="px-8 py-3 rounded-xl font-bold transition-all hover:scale-105"
            style={{ 
              background: 'rgba(255, 255, 255, 0.72)',
              backdropFilter: 'blur(64px)',
              border: '2px solid rgba(252, 184, 0, 0.5)',
              color: '#222222',
              boxShadow: '0 4px 18px rgba(0, 0, 0, 0.06)'
            }}
          >
            Load More Products
          </button>
        </div>
      </div>
    </section>
  );
}