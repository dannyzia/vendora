import React, { useState } from 'react';
import { MapPin, Truck, CreditCard, Shield, Check } from 'lucide-react';

export default function CheckoutPage() {
  const [paymentMethod, setPaymentMethod] = useState('card');
  
  const cartItems = [
    { emoji: '📱', name: 'Smartphone Pro Max 5G', price: 32999, quantity: 1 },
    { emoji: '🎧', name: 'Wireless Headphones', price: 1899, quantity: 2 }
  ];

  const subtotal = cartItems.reduce((sum, item) => sum + item.price * item.quantity, 0);
  const shipping = 150;
  const total = subtotal + shipping;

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
          <h1 className="text-4xl font-bold mb-2" style={{ color: '#222222' }}>Checkout</h1>
          <p className="text-gray-600">Complete your purchase</p>
        </div>

        {/* Progress Steps */}
        <div 
          className="rounded-2xl p-6 mb-8"
          style={{
            background: 'rgba(255, 255, 255, 0.72)',
            backdropFilter: 'blur(64px)',
            boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
            border: '1px solid rgba(255, 255, 255, 0.5)',
            filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
          }}
        >
          <div className="flex items-center justify-between">
            {[
              { step: 1, label: 'Cart', active: true, complete: true },
              { step: 2, label: 'Checkout', active: true, complete: false },
              { step: 3, label: 'Payment', active: false, complete: false },
              { step: 4, label: 'Complete', active: false, complete: false }
            ].map((item, idx) => (
              <React.Fragment key={item.step}>
                <div className="flex flex-col items-center">
                  <div 
                    className="w-12 h-12 rounded-full flex items-center justify-center mb-2 transition-all"
                    style={{
                      background: item.complete || item.active
                        ? 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
                        : 'rgba(0, 0, 0, 0.05)',
                      boxShadow: item.active ? '0 4px 12px rgba(252, 184, 0, 0.3)' : 'none'
                    }}
                  >
                    {item.complete ? (
                      <Check className="w-6 h-6 text-white" />
                    ) : (
                      <span className={`font-bold ${item.active ? 'text-white' : 'text-gray-400'}`}>
                        {item.step}
                      </span>
                    )}
                  </div>
                  <span className={`text-sm font-semibold ${item.active ? 'text-gray-800' : 'text-gray-400'}`}>
                    {item.label}
                  </span>
                </div>
                {idx < 3 && (
                  <div 
                    className="flex-1 h-1 mx-4 rounded-full"
                    style={{
                      background: item.complete ? '#FCB800' : 'rgba(0, 0, 0, 0.05)'
                    }}
                  />
                )}
              </React.Fragment>
            ))}
          </div>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Forms */}
          <div className="lg:col-span-2 space-y-6">
            {/* Shipping Address */}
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
              <div className="flex items-center gap-3 mb-6">
                <MapPin className="w-6 h-6" style={{ color: '#FCB800' }} />
                <h2 className="text-xl font-bold" style={{ color: '#222222' }}>Shipping Address</h2>
              </div>
              
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-sm font-semibold mb-2">Full Name</label>
                  <input
                    type="text"
                    placeholder="Enter your full name"
                    className="w-full px-4 py-3 rounded-xl outline-none"
                    style={{
                      background: 'rgba(255, 255, 255, 0.8)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  />
                </div>
                <div>
                  <label className="block text-sm font-semibold mb-2">Phone Number</label>
                  <input
                    type="tel"
                    placeholder="+880 1234-567890"
                    className="w-full px-4 py-3 rounded-xl outline-none"
                    style={{
                      background: 'rgba(255, 255, 255, 0.8)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  />
                </div>
                <div className="md:col-span-2">
                  <label className="block text-sm font-semibold mb-2">Street Address</label>
                  <input
                    type="text"
                    placeholder="House/Flat No., Street Name"
                    className="w-full px-4 py-3 rounded-xl outline-none"
                    style={{
                      background: 'rgba(255, 255, 255, 0.8)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  />
                </div>
                <div>
                  <label className="block text-sm font-semibold mb-2">City</label>
                  <input
                    type="text"
                    placeholder="Dhaka"
                    className="w-full px-4 py-3 rounded-xl outline-none"
                    style={{
                      background: 'rgba(255, 255, 255, 0.8)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  />
                </div>
                <div>
                  <label className="block text-sm font-semibold mb-2">Postal Code</label>
                  <input
                    type="text"
                    placeholder="1213"
                    className="w-full px-4 py-3 rounded-xl outline-none"
                    style={{
                      background: 'rgba(255, 255, 255, 0.8)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  />
                </div>
              </div>
            </div>

            {/* Delivery Method */}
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
              <div className="flex items-center gap-3 mb-6">
                <Truck className="w-6 h-6" style={{ color: '#FCB800' }} />
                <h2 className="text-xl font-bold" style={{ color: '#222222' }}>Delivery Method</h2>
              </div>
              
              <div className="space-y-3">
                {[
                  { id: 'standard', name: 'Standard Delivery', time: '3-5 Business Days', cost: 150 },
                  { id: 'express', name: 'Express Delivery', time: '1-2 Business Days', cost: 300 },
                  { id: 'same-day', name: 'Same Day Delivery', time: 'Today (Order before 2 PM)', cost: 500 }
                ].map((method) => (
                  <label
                    key={method.id}
                    className="flex items-center justify-between p-4 rounded-xl cursor-pointer transition-all hover:scale-102"
                    style={{
                      background: 'rgba(255, 255, 255, 0.5)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  >
                    <div className="flex items-center gap-3">
                      <input
                        type="radio"
                        name="delivery"
                        defaultChecked={method.id === 'standard'}
                        className="w-5 h-5"
                      />
                      <div>
                        <p className="font-semibold">{method.name}</p>
                        <p className="text-sm text-gray-500">{method.time}</p>
                      </div>
                    </div>
                    <span className="font-bold">৳{method.cost}</span>
                  </label>
                ))}
              </div>
            </div>

            {/* Payment Method */}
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
              <div className="flex items-center gap-3 mb-6">
                <CreditCard className="w-6 h-6" style={{ color: '#FCB800' }} />
                <h2 className="text-xl font-bold" style={{ color: '#222222' }}>Payment Method</h2>
              </div>
              
              <div className="grid grid-cols-1 md:grid-cols-3 gap-3 mb-6">
                {[
                  { id: 'card', name: 'Card', icon: '💳' },
                  { id: 'bkash', name: 'bKash', icon: '📱' },
                  { id: 'cod', name: 'Cash on Delivery', icon: '💵' }
                ].map((method) => (
                  <button
                    key={method.id}
                    onClick={() => setPaymentMethod(method.id)}
                    className="p-4 rounded-xl transition-all hover:scale-105"
                    style={{
                      background: paymentMethod === method.id 
                        ? 'rgba(252, 184, 0, 0.2)' 
                        : 'rgba(255, 255, 255, 0.5)',
                      backdropFilter: 'blur(20px)',
                      border: paymentMethod === method.id 
                        ? '2px solid #FCB800' 
                        : '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  >
                    <div className="text-3xl mb-2">{method.icon}</div>
                    <p className="font-semibold text-sm">{method.name}</p>
                  </button>
                ))}
              </div>

              {paymentMethod === 'card' && (
                <div className="space-y-4">
                  <div>
                    <label className="block text-sm font-semibold mb-2">Card Number</label>
                    <input
                      type="text"
                      placeholder="1234 5678 9012 3456"
                      className="w-full px-4 py-3 rounded-xl outline-none"
                      style={{
                        background: 'rgba(255, 255, 255, 0.8)',
                        backdropFilter: 'blur(20px)',
                        border: '1px solid rgba(0, 0, 0, 0.05)'
                      }}
                    />
                  </div>
                  <div className="grid grid-cols-2 gap-4">
                    <div>
                      <label className="block text-sm font-semibold mb-2">Expiry Date</label>
                      <input
                        type="text"
                        placeholder="MM/YY"
                        className="w-full px-4 py-3 rounded-xl outline-none"
                        style={{
                          background: 'rgba(255, 255, 255, 0.8)',
                          backdropFilter: 'blur(20px)',
                          border: '1px solid rgba(0, 0, 0, 0.05)'
                        }}
                      />
                    </div>
                    <div>
                      <label className="block text-sm font-semibold mb-2">CVV</label>
                      <input
                        type="text"
                        placeholder="123"
                        className="w-full px-4 py-3 rounded-xl outline-none"
                        style={{
                          background: 'rgba(255, 255, 255, 0.8)',
                          backdropFilter: 'blur(20px)',
                          border: '1px solid rgba(0, 0, 0, 0.05)'
                        }}
                      />
                    </div>
                  </div>
                </div>
              )}

              {paymentMethod === 'bkash' && (
                <div>
                  <label className="block text-sm font-semibold mb-2">bKash Number</label>
                  <input
                    type="tel"
                    placeholder="+880 1XXX-XXXXXX"
                    className="w-full px-4 py-3 rounded-xl outline-none"
                    style={{
                      background: 'rgba(255, 255, 255, 0.8)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.05)'
                    }}
                  />
                </div>
              )}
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

              {/* Cart Items */}
              <div className="space-y-3 mb-6">
                {cartItems.map((item, idx) => (
                  <div key={idx} className="flex gap-3">
                    <div 
                      className="w-16 h-16 rounded-xl flex items-center justify-center flex-shrink-0"
                      style={{ background: 'rgba(249, 249, 249, 0.5)' }}
                    >
                      <div className="text-3xl">{item.emoji}</div>
                    </div>
                    <div className="flex-1">
                      <p className="font-semibold text-sm mb-1">{item.name}</p>
                      <p className="text-xs text-gray-500">Qty: {item.quantity}</p>
                      <p className="font-bold">৳{(item.price * item.quantity).toLocaleString()}</p>
                    </div>
                  </div>
                ))}
              </div>

              {/* Summary Lines */}
              <div className="space-y-3 mb-6 pb-6" style={{ borderBottom: '1px solid rgba(0, 0, 0, 0.1)' }}>
                <div className="flex justify-between">
                  <span className="text-gray-600">Subtotal</span>
                  <span className="font-semibold">৳{subtotal.toLocaleString()}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-gray-600">Shipping</span>
                  <span className="font-semibold">৳{shipping.toLocaleString()}</span>
                </div>
              </div>

              {/* Total */}
              <div className="flex justify-between text-xl font-bold mb-6">
                <span style={{ color: '#222222' }}>Total</span>
                <span style={{ color: '#F14705' }}>৳{total.toLocaleString()}</span>
              </div>

              {/* Place Order Button */}
              <button 
                className="w-full py-4 rounded-xl font-bold text-white transition-all hover:scale-105 flex items-center justify-center gap-2 mb-4"
                style={{
                  background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)',
                  boxShadow: '0 4px 18px rgba(252, 184, 0, 0.35)'
                }}
              >
                <Shield className="w-5 h-5" />
                Place Order
              </button>

              {/* Security Note */}
              <div 
                className="p-3 rounded-xl"
                style={{
                  background: 'rgba(76, 175, 80, 0.1)',
                  backdropFilter: 'blur(20px)'
                }}
              >
                <div className="flex items-center gap-2 text-sm text-gray-700">
                  <Shield className="w-4 h-4 flex-shrink-0" style={{ color: '#4CAF50' }} />
                  <span>Secure checkout. Your data is encrypted and protected.</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
