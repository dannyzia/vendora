import React, { useState } from 'react';
import { X, Plus, Minus, ShoppingCart, Tag, ArrowRight, Truck, Shield } from 'lucide-react';

export default function CartPage() {
  const [cartItems, setCartItems] = useState([
    { id: 1, emoji: '📱', name: 'Smartphone Pro Max 5G', price: 32999, quantity: 1, vendor: 'TechMart' },
    { id: 2, emoji: '🎧', name: 'Wireless Headphones', price: 1899, quantity: 2, vendor: 'AudioPro' },
    { id: 3, emoji: '⌚', name: 'Smart Watch Pro', price: 3299, quantity: 1, vendor: 'WatchWorld' }
  ]);

  const updateQuantity = (id: number, delta: number) => {
    setCartItems(items =>
      items.map(item =>
        item.id === id
          ? { ...item, quantity: Math.max(1, item.quantity + delta) }
          : item
      )
    );
  };

  const removeItem = (id: number) => {
    setCartItems(items => items.filter(item => item.id !== id));
  };

  const subtotal = cartItems.reduce((sum, item) => sum + item.price * item.quantity, 0);
  const shipping = 150;
  const discount = 500;
  const total = subtotal + shipping - discount;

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
        {/* Header */}
        <div className="mb-8">
          <h1 className="text-4xl font-bold mb-2" style={{ color: '#222222' }}>Shopping Cart</h1>
          <p className="text-gray-600">{cartItems.length} items in your cart</p>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Cart Items */}
          <div className="lg:col-span-2 space-y-4">
            {cartItems.map((item) => (
              <div 
                key={item.id}
                className="rounded-2xl p-6 flex gap-6"
                style={{
                  background: 'rgba(255, 255, 255, 0.72)',
                  backdropFilter: 'blur(64px)',
                  boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                  border: '1px solid rgba(255, 255, 255, 0.5)',
                  filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
                }}
              >
                {/* Product Image */}
                <div 
                  className="w-32 h-32 rounded-2xl flex items-center justify-center flex-shrink-0"
                  style={{
                    background: 'rgba(249, 249, 249, 0.5)'
                  }}
                >
                  <div className="text-6xl">{item.emoji}</div>
                </div>

                {/* Product Info */}
                <div className="flex-1">
                  <div className="flex items-start justify-between mb-2">
                    <div>
                      <h3 className="font-bold text-lg mb-1">{item.name}</h3>
                      <p className="text-sm text-gray-500">Sold by: {item.vendor}</p>
                    </div>
                    <button 
                      onClick={() => removeItem(item.id)}
                      className="w-8 h-8 rounded-lg flex items-center justify-center transition-all hover:scale-105"
                      style={{
                        background: 'rgba(239, 68, 68, 0.1)'
                      }}
                    >
                      <X className="w-4 h-4 text-red-500" />
                    </button>
                  </div>

                  <div className="flex items-end justify-between mt-4">
                    {/* Quantity Controls */}
                    <div 
                      className="flex items-center gap-3 px-3 py-2 rounded-xl"
                      style={{
                        background: 'rgba(255, 255, 255, 0.65)',
                        backdropFilter: 'blur(20px)',
                        boxShadow: '0 2px 8px rgba(0, 0, 0, 0.05)'
                      }}
                    >
                      <button 
                        onClick={() => updateQuantity(item.id, -1)}
                        className="w-7 h-7 rounded-lg flex items-center justify-center transition-all hover:scale-105"
                        style={{
                          background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
                        }}
                      >
                        <Minus className="w-4 h-4" />
                      </button>
                      <span className="font-bold w-8 text-center">{item.quantity}</span>
                      <button 
                        onClick={() => updateQuantity(item.id, 1)}
                        className="w-7 h-7 rounded-lg flex items-center justify-center transition-all hover:scale-105"
                        style={{
                          background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
                        }}
                      >
                        <Plus className="w-4 h-4" />
                      </button>
                    </div>

                    {/* Price */}
                    <div className="text-right">
                      <div className="text-2xl font-bold" style={{ color: '#222222' }}>
                        ৳{(item.price * item.quantity).toLocaleString()}
                      </div>
                      <div className="text-sm text-gray-500">৳{item.price.toLocaleString()} each</div>
                    </div>
                  </div>
                </div>
              </div>
            ))}

            {/* Coupon Code */}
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
              <div className="flex items-center gap-2 mb-3">
                <Tag className="w-5 h-5" style={{ color: '#FCB800' }} />
                <h3 className="font-bold">Have a Coupon Code?</h3>
              </div>
              <div className="flex gap-3">
                <input
                  type="text"
                  placeholder="Enter coupon code"
                  className="flex-1 px-4 py-3 rounded-xl outline-none"
                  style={{
                    background: 'rgba(255, 255, 255, 0.8)',
                    backdropFilter: 'blur(20px)',
                    border: '1px solid rgba(0, 0, 0, 0.05)'
                  }}
                />
                <button 
                  className="px-6 py-3 rounded-xl font-bold transition-all hover:scale-105"
                  style={{
                    background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #222222 0%, #1A1A1A 100%)',
                    color: 'white',
                    boxShadow: '0 4px 12px rgba(34, 34, 34, 0.3)'
                  }}
                >
                  Apply
                </button>
              </div>
            </div>
          </div>

          {/* Order Summary */}
          <div className="lg:col-span-1">
            <div 
              className="rounded-2xl p-6 sticky top-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '1px solid rgba(255, 255, 255, 0.5)',
                filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
              }}
            >
              <h2 className="text-xl font-bold mb-6" style={{ color: '#222222' }}>Order Summary</h2>

              {/* Summary Lines */}
              <div className="space-y-4 mb-6">
                <div className="flex justify-between">
                  <span className="text-gray-600">Subtotal</span>
                  <span className="font-semibold">৳{subtotal.toLocaleString()}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-gray-600">Shipping</span>
                  <span className="font-semibold">৳{shipping.toLocaleString()}</span>
                </div>
                <div className="flex justify-between text-green-600">
                  <span>Discount</span>
                  <span className="font-semibold">-৳{discount.toLocaleString()}</span>
                </div>
                <div 
                  className="border-t pt-4"
                  style={{ borderColor: 'rgba(0, 0, 0, 0.1)' }}
                >
                  <div className="flex justify-between text-xl font-bold">
                    <span style={{ color: '#222222' }}>Total</span>
                    <span style={{ color: '#F14705' }}>৳{total.toLocaleString()}</span>
                  </div>
                </div>
              </div>

              {/* Checkout Button */}
              <button 
                className="w-full py-4 rounded-xl font-bold text-white transition-all hover:scale-105 flex items-center justify-center gap-2 mb-4"
                style={{
                  background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                  boxShadow: '0 4px 18px rgba(252, 184, 0, 0.35)'
                }}
              >
                Proceed to Checkout
                <ArrowRight className="w-5 h-5" />
              </button>

              <button 
                className="w-full py-3 rounded-xl font-semibold transition-all hover:scale-105"
                style={{
                  background: 'rgba(255, 255, 255, 0.65)',
                  backdropFilter: 'blur(20px)',
                  border: '1px solid rgba(0, 0, 0, 0.08)'
                }}
              >
                Continue Shopping
              </button>

              {/* Features */}
              <div className="grid grid-cols-1 gap-3 mt-6">
                {[
                  { icon: Truck, label: 'Free Delivery on orders above ৳500' },
                  { icon: Shield, label: 'Secure Payment & Data Protection' }
                ].map((feature, idx) => (
                  <div 
                    key={idx}
                    className="flex items-center gap-3 p-3 rounded-xl"
                    style={{
                      background: 'rgba(255, 255, 255, 0.5)',
                      backdropFilter: 'blur(20px)'
                    }}
                  >
                    <feature.icon className="w-5 h-5 flex-shrink-0" style={{ color: '#FCB800' }} />
                    <p className="text-sm">{feature.label}</p>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </div>

        {/* Empty Cart Message */}
        {cartItems.length === 0 && (
          <div 
            className="rounded-3xl p-12 text-center"
            style={{
              background: 'rgba(255, 255, 255, 0.72)',
              backdropFilter: 'blur(64px)',
              boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
              border: '1px solid rgba(255, 255, 255, 0.5)',
              filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
            }}
          >
            <ShoppingCart className="w-24 h-24 mx-auto mb-4 text-gray-300" />
            <h2 className="text-2xl font-bold mb-2" style={{ color: '#222222' }}>Your cart is empty</h2>
            <p className="text-gray-600 mb-6">Add some products to get started!</p>
            <button 
              className="px-8 py-3 rounded-xl font-bold text-white transition-all hover:scale-105"
              style={{
                background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                boxShadow: '0 4px 18px rgba(252, 184, 0, 0.35)'
              }}
            >
              Start Shopping
            </button>
          </div>
        )}
      </div>
    </div>
  );
}
