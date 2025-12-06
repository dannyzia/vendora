import React, { useState } from 'react';
import { Heart, Share2, Star, ShoppingCart, Truck, Shield, ArrowLeftRight, Store, MapPin, Phone, MessageCircle, Plus, Minus, ChevronRight } from 'lucide-react';

export default function ProductDetailPage() {
  const [quantity, setQuantity] = useState(1);
  const [selectedImage, setSelectedImage] = useState(0);

  const productImages = ['📱', '📱', '📱', '📱'];
  const relatedProducts = [
    { emoji: '🎧', name: 'Wireless Headphones', price: 1899, rating: 4.5 },
    { emoji: '⌚', name: 'Smart Watch Pro', price: 3299, rating: 4.8 },
    { emoji: '💻', name: 'Laptop Stand', price: 899, rating: 4.2 },
    { emoji: '🔌', name: 'USB-C Cable', price: 299, rating: 4.6 }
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
            top: '30%',
            background: 'radial-gradient(circle, #F14705, #FF8A65)',
            opacity: 0.25,
            filter: 'blur(100px)'
          }}
        />
      </div>

      <div className="relative">
        {/* Breadcrumb */}
        <div className="max-w-7xl mx-auto px-4 py-6">
          <div className="flex items-center gap-2 text-sm text-gray-600">
            <a href="#" className="hover:text-yellow-600">Home</a>
            <ChevronRight className="w-4 h-4" />
            <a href="#" className="hover:text-yellow-600">Electronics</a>
            <ChevronRight className="w-4 h-4" />
            <span className="font-semibold text-gray-800">Smartphone Pro Max</span>
          </div>
        </div>

        {/* Main Product Section */}
        <div className="max-w-7xl mx-auto px-4 pb-8">
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
            {/* Left: Product Images */}
            <div>
              {/* Main Image */}
              <div 
                className="rounded-3xl p-12 mb-4 flex items-center justify-center"
                style={{
                  background: 'rgba(255, 255, 255, 0.72)',
                  backdropFilter: 'blur(64px)',
                  boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                  border: '1px solid rgba(255, 255, 255, 0.5)',
                  filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))',
                  minHeight: '500px'
                }}
              >
                <div className="text-9xl">{productImages[selectedImage]}</div>
              </div>

              {/* Thumbnail Gallery */}
              <div className="grid grid-cols-4 gap-3">
                {productImages.map((emoji, idx) => (
                  <button
                    key={idx}
                    onClick={() => setSelectedImage(idx)}
                    className="rounded-2xl p-6 flex items-center justify-center transition-all hover:scale-105"
                    style={{
                      background: selectedImage === idx ? 'rgba(252, 184, 0, 0.2)' : 'rgba(255, 255, 255, 0.72)',
                      backdropFilter: 'blur(64px)',
                      boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                      border: selectedImage === idx ? '2px solid #FCB800' : '1px solid rgba(255, 255, 255, 0.5)'
                    }}
                  >
                    <div className="text-4xl">{emoji}</div>
                  </button>
                ))}
              </div>
            </div>

            {/* Right: Product Info */}
            <div>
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
                {/* Title & Actions */}
                <div className="flex items-start justify-between mb-4">
                  <h1 className="text-3xl font-bold" style={{ color: '#222222' }}>
                    Smartphone Pro Max 5G
                  </h1>
                  <div className="flex gap-2">
                    <button 
                      className="w-10 h-10 rounded-xl flex items-center justify-center transition-all hover:scale-105"
                      style={{
                        background: 'rgba(255, 255, 255, 0.65)',
                        backdropFilter: 'blur(20px)',
                        boxShadow: '0 2px 8px rgba(0, 0, 0, 0.05)'
                      }}
                    >
                      <Heart className="w-5 h-5" />
                    </button>
                    <button 
                      className="w-10 h-10 rounded-xl flex items-center justify-center transition-all hover:scale-105"
                      style={{
                        background: 'rgba(255, 255, 255, 0.65)',
                        backdropFilter: 'blur(20px)',
                        boxShadow: '0 2px 8px rgba(0, 0, 0, 0.05)'
                      }}
                    >
                      <Share2 className="w-5 h-5" />
                    </button>
                  </div>
                </div>

                {/* Rating & Reviews */}
                <div className="flex items-center gap-4 mb-6">
                  <div className="flex items-center gap-1">
                    {[1, 2, 3, 4, 5].map((star) => (
                      <Star key={star} className="w-5 h-5 fill-yellow-400 text-yellow-400" />
                    ))}
                  </div>
                  <span className="text-sm text-gray-600">(245 Reviews)</span>
                  <span 
                    className="px-3 py-1 rounded-full text-sm font-semibold"
                    style={{
                      background: 'rgba(76, 175, 80, 0.15)',
                      color: '#4CAF50'
                    }}
                  >
                    In Stock
                  </span>
                </div>

                {/* Price */}
                <div className="mb-6">
                  <div className="flex items-baseline gap-3">
                    <div className="text-4xl font-bold" style={{ color: '#F14705' }}>
                      ৳32,999
                    </div>
                    <div className="text-xl text-gray-400 line-through">৳45,999</div>
                    <div 
                      className="px-3 py-1 rounded-lg text-sm font-bold text-white"
                      style={{
                        background: 'radial-gradient(118.75% 157.07% at 34.74% -18.75%, #F14705 0%, #D32F2F 100%)',
                        boxShadow: '-2px 4px 12px rgba(241, 71, 5, 0.3)'
                      }}
                    >
                      -28% OFF
                    </div>
                  </div>
                  <p className="text-sm text-gray-500 mt-2">Tax included. Shipping calculated at checkout.</p>
                </div>

                {/* Specifications */}
                <div className="mb-6">
                  <h3 className="font-bold mb-3 text-lg">Key Specifications</h3>
                  <div className="grid grid-cols-2 gap-3">
                    {[
                      { label: 'Display', value: '6.7" AMOLED' },
                      { label: 'Processor', value: 'Snapdragon 8 Gen 2' },
                      { label: 'RAM', value: '12GB' },
                      { label: 'Storage', value: '256GB' },
                      { label: 'Camera', value: '50MP Triple' },
                      { label: 'Battery', value: '5000mAh' }
                    ].map((spec, idx) => (
                      <div 
                        key={idx}
                        className="p-3 rounded-xl"
                        style={{
                          background: 'rgba(255, 255, 255, 0.5)',
                          backdropFilter: 'blur(20px)'
                        }}
                      >
                        <p className="text-xs text-gray-500">{spec.label}</p>
                        <p className="font-semibold">{spec.value}</p>
                      </div>
                    ))}
                  </div>
                </div>

                {/* Quantity Selector */}
                <div className="mb-6">
                  <label className="font-bold mb-3 block">Quantity</label>
                  <div className="flex items-center gap-4">
                    <div 
                      className="flex items-center gap-4 px-4 py-2 rounded-xl"
                      style={{
                        background: 'rgba(255, 255, 255, 0.65)',
                        backdropFilter: 'blur(20px)',
                        boxShadow: '0 2px 8px rgba(0, 0, 0, 0.05)'
                      }}
                    >
                      <button 
                        onClick={() => setQuantity(Math.max(1, quantity - 1))}
                        className="w-8 h-8 rounded-lg flex items-center justify-center transition-all hover:scale-105"
                        style={{
                          background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
                        }}
                      >
                        <Minus className="w-4 h-4" />
                      </button>
                      <span className="font-bold w-12 text-center">{quantity}</span>
                      <button 
                        onClick={() => setQuantity(quantity + 1)}
                        className="w-8 h-8 rounded-lg flex items-center justify-center transition-all hover:scale-105"
                        style={{
                          background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
                        }}
                      >
                        <Plus className="w-4 h-4" />
                      </button>
                    </div>
                  </div>
                </div>

                {/* Action Buttons */}
                <div className="grid grid-cols-2 gap-3 mb-6">
                  <button 
                    className="py-4 rounded-xl font-bold text-white transition-all hover:scale-105 flex items-center justify-center gap-2"
                    style={{
                      background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                      boxShadow: '0 4px 18px rgba(252, 184, 0, 0.35)'
                    }}
                  >
                    <ShoppingCart className="w-5 h-5" />
                    Add to Cart
                  </button>
                  <button 
                    className="py-4 rounded-xl font-bold text-white transition-all hover:scale-105"
                    style={{
                      background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #F14705 0%, #D32F2F 100%)',
                      boxShadow: '0 4px 18px rgba(241, 71, 5, 0.35)'
                    }}
                  >
                    Buy Now
                  </button>
                </div>

                {/* Features */}
                <div className="grid grid-cols-3 gap-3">
                  {[
                    { icon: Truck, label: 'Free Shipping' },
                    { icon: Shield, label: '1 Year Warranty' },
                    { icon: ArrowLeftRight, label: '7 Days Return' }
                  ].map((feature, idx) => (
                    <div 
                      key={idx}
                      className="p-3 rounded-xl text-center"
                      style={{
                        background: 'rgba(255, 255, 255, 0.5)',
                        backdropFilter: 'blur(20px)'
                      }}
                    >
                      <feature.icon className="w-5 h-5 mx-auto mb-2" style={{ color: '#FCB800' }} />
                      <p className="text-xs font-semibold">{feature.label}</p>
                    </div>
                  ))}
                </div>
              </div>

              {/* Vendor Info */}
              <div 
                className="rounded-3xl p-6 mt-6"
                style={{
                  background: 'rgba(255, 255, 255, 0.72)',
                  backdropFilter: 'blur(64px)',
                  boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                  border: '1px solid rgba(255, 255, 255, 0.5)',
                  filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
                }}
              >
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-3">
                    <div 
                      className="w-12 h-12 rounded-xl flex items-center justify-center text-white font-bold"
                      style={{
                        background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F14705 100%)',
                        boxShadow: '0 4px 12px rgba(252, 184, 0, 0.3)'
                      }}
                    >
                      <Store className="w-6 h-6" />
                    </div>
                    <div>
                      <h4 className="font-bold">TechMart Electronics</h4>
                      <div className="flex items-center gap-1">
                        <Star className="w-3 h-3 fill-yellow-400 text-yellow-400" />
                        <span className="text-xs text-gray-500">4.8 (1.2k reviews)</span>
                      </div>
                    </div>
                  </div>
                  <div className="flex gap-2">
                    <button 
                      className="w-10 h-10 rounded-xl flex items-center justify-center transition-all hover:scale-105"
                      style={{
                        background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
                      }}
                    >
                      <MessageCircle className="w-5 h-5" />
                    </button>
                    <button 
                      className="px-4 py-2 rounded-xl font-semibold transition-all hover:scale-105"
                      style={{
                        background: 'rgba(255, 255, 255, 0.65)',
                        backdropFilter: 'blur(20px)',
                        border: '1px solid rgba(252, 184, 0, 0.3)'
                      }}
                    >
                      Visit Store
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {/* Product Details Tabs */}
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
            <h2 className="text-2xl font-bold mb-6" style={{ color: '#222222' }}>Product Description</h2>
            <div className="prose max-w-none text-gray-700">
              <p className="mb-4">
                Experience the ultimate in smartphone technology with the Smartphone Pro Max 5G. Featuring a stunning 
                6.7-inch AMOLED display with 120Hz refresh rate, this device delivers buttery-smooth scrolling and 
                vibrant colors that bring your content to life.
              </p>
              <p className="mb-4">
                Powered by the latest Snapdragon 8 Gen 2 processor and 12GB of RAM, multitasking has never been 
                smoother. Whether you're gaming, streaming, or working on the go, this phone handles it all with ease.
              </p>
              <h3 className="font-bold text-lg mb-3">Key Features:</h3>
              <ul className="list-disc list-inside space-y-2 mb-4">
                <li>50MP triple camera system with AI enhancement</li>
                <li>5000mAh battery with 65W fast charging</li>
                <li>256GB storage with expandable memory</li>
                <li>5G connectivity for blazing-fast speeds</li>
                <li>IP68 water and dust resistance</li>
                <li>In-display fingerprint sensor</li>
              </ul>
            </div>
          </div>

          {/* Related Products */}
          <div>
            <h2 className="text-2xl font-bold mb-6" style={{ color: '#222222' }}>Related Products</h2>
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
              {relatedProducts.map((product, idx) => (
                <div 
                  key={idx}
                  className="rounded-2xl overflow-hidden hover:shadow-xl transition-all group cursor-pointer"
                  style={{ 
                    background: 'rgba(255, 255, 255, 0.72)',
                    backdropFilter: 'blur(64px)',
                    boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                    border: '1px solid rgba(255, 255, 255, 0.5)'
                  }}
                >
                  <div 
                    className="flex items-center justify-center p-8"
                    style={{ background: 'rgba(249, 249, 249, 0.5)' }}
                  >
                    <div className="text-6xl">{product.emoji}</div>
                  </div>
                  <div className="p-4">
                    <h3 className="font-bold mb-2">{product.name}</h3>
                    <div className="flex items-center gap-1 mb-2">
                      {[1, 2, 3, 4, 5].map((star) => (
                        <Star key={star} className="w-3 h-3 fill-yellow-400 text-yellow-400" />
                      ))}
                      <span className="text-xs text-gray-500 ml-1">{product.rating}</span>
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
        </div>
      </div>
    </div>
  );
}
