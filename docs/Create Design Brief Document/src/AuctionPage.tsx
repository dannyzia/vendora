import React, { useState } from 'react';
import { Hammer, Clock, User, TrendingUp, History, Bell, Star, Eye } from 'lucide-react';

export default function AuctionPage() {
  const [bidAmount, setBidAmount] = useState('');
  
  const currentBid = 28500;
  const minimumBid = 29000;
  const timeRemaining = { hours: 2, minutes: 34, seconds: 12 };
  
  const bidHistory = [
    { user: 'User****789', amount: 28500, time: '2 mins ago', isHighest: true },
    { user: 'User****456', amount: 27800, time: '5 mins ago', isHighest: false },
    { user: 'User****123', amount: 27000, time: '12 mins ago', isHighest: false },
    { user: 'User****321', amount: 26500, time: '18 mins ago', isHighest: false },
    { user: 'User****654', amount: 26000, time: '25 mins ago', isHighest: false }
  ];

  const relatedAuctions = [
    { emoji: '💻', name: 'Gaming Laptop', currentBid: 45000, ends: '3h 20m', bids: 45 },
    { emoji: '📷', name: 'DSLR Camera', currentBid: 32000, ends: '5h 10m', bids: 32 },
    { emoji: '🎮', name: 'PlayStation 5', currentBid: 38000, ends: '1h 45m', bids: 67 },
    { emoji: '⌚', name: 'Luxury Watch', currentBid: 15000, ends: '4h 30m', bids: 28 }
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

      <div className="relative max-w-7xl mx-auto px-4 py-8">
        {/* Live Badge */}
        <div className="flex items-center gap-2 mb-4">
          <div 
            className="px-4 py-2 rounded-xl text-white font-bold flex items-center gap-2 animate-pulse"
            style={{
              background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #F14705 0%, #D32F2F 100%)',
              boxShadow: '0 4px 18px rgba(241, 71, 5, 0.35)'
            }}
          >
            <div className="w-2 h-2 bg-white rounded-full animate-ping" />
            LIVE AUCTION
          </div>
          <div 
            className="px-4 py-2 rounded-xl flex items-center gap-2"
            style={{
              background: 'rgba(255, 255, 255, 0.72)',
              backdropFilter: 'blur(64px)',
              boxShadow: '0 2px 8px rgba(0, 0, 0, 0.05)'
            }}
          >
            <Eye className="w-4 h-4" />
            <span className="font-semibold">234 watching</span>
          </div>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Main Auction Content */}
          <div className="lg:col-span-2 space-y-6">
            {/* Product Images */}
            <div 
              className="rounded-3xl p-12 flex items-center justify-center"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '1px solid rgba(255, 255, 255, 0.5)',
                filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))',
                minHeight: '500px'
              }}
            >
              <div className="text-9xl">📱</div>
            </div>

            {/* Product Details */}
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
              <h1 className="text-3xl font-bold mb-2" style={{ color: '#222222' }}>
                Smartphone Pro Max 5G - Brand New Sealed
              </h1>
              <div className="flex items-center gap-4 mb-6">
                <div className="flex items-center gap-1">
                  <Star className="w-5 h-5 fill-yellow-400 text-yellow-400" />
                  <Star className="w-5 h-5 fill-yellow-400 text-yellow-400" />
                  <Star className="w-5 h-5 fill-yellow-400 text-yellow-400" />
                  <Star className="w-5 h-5 fill-yellow-400 text-yellow-400" />
                  <Star className="w-5 h-5 fill-yellow-400 text-yellow-400" />
                </div>
                <span className="text-sm text-gray-500">Seller Rating: 5.0</span>
              </div>

              <h3 className="font-bold text-lg mb-3">Description</h3>
              <p className="text-gray-700 mb-4">
                Brand new, sealed Smartphone Pro Max 5G with full warranty. This premium device features 
                the latest technology and comes with all original accessories in the box. Perfect condition, 
                never opened.
              </p>

              <h3 className="font-bold text-lg mb-3">Specifications</h3>
              <div className="grid grid-cols-2 gap-3">
                {[
                  { label: 'Condition', value: 'Brand New' },
                  { label: 'Warranty', value: '1 Year Official' },
                  { label: 'Display', value: '6.7" AMOLED' },
                  { label: 'Storage', value: '256GB' },
                  { label: 'RAM', value: '12GB' },
                  { label: 'Color', value: 'Midnight Black' }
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

            {/* Bid History */}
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
              <div className="flex items-center gap-3 mb-6">
                <History className="w-6 h-6" style={{ color: '#FCB800' }} />
                <h2 className="text-xl font-bold" style={{ color: '#222222' }}>Bid History</h2>
                <span 
                  className="px-3 py-1 rounded-full text-sm font-semibold"
                  style={{
                    background: 'rgba(252, 184, 0, 0.15)',
                    color: '#FCB800'
                  }}
                >
                  {bidHistory.length} bids
                </span>
              </div>

              <div className="space-y-3">
                {bidHistory.map((bid, idx) => (
                  <div 
                    key={idx}
                    className="flex items-center justify-between p-4 rounded-xl"
                    style={{
                      background: bid.isHighest ? 'rgba(252, 184, 0, 0.1)' : 'rgba(255, 255, 255, 0.5)',
                      backdropFilter: 'blur(20px)',
                      border: bid.isHighest ? '1px solid rgba(252, 184, 0, 0.3)' : 'none'
                    }}
                  >
                    <div className="flex items-center gap-3">
                      <div 
                        className="w-10 h-10 rounded-full flex items-center justify-center"
                        style={{
                          background: bid.isHighest 
                            ? 'radial-gradient(117.97% 117.97% at 0% -9.38%, #FCB800 0%, #F9A825 100%)'
                            : 'rgba(0, 0, 0, 0.05)'
                        }}
                      >
                        <User className={`w-5 h-5 ${bid.isHighest ? 'text-white' : 'text-gray-400'}`} />
                      </div>
                      <div>
                        <p className="font-semibold">{bid.user}</p>
                        <p className="text-xs text-gray-500">{bid.time}</p>
                      </div>
                    </div>
                    <div className="text-right">
                      <p className="text-xl font-bold" style={{ color: bid.isHighest ? '#FCB800' : '#222222' }}>
                        ৳{bid.amount.toLocaleString()}
                      </p>
                      {bid.isHighest && (
                        <span className="text-xs font-semibold" style={{ color: '#FCB800' }}>
                          Highest Bid
                        </span>
                      )}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          </div>

          {/* Bidding Panel */}
          <div className="lg:col-span-1">
            <div 
              className="rounded-3xl p-6 sticky top-4"
              style={{
                background: 'rgba(255, 255, 255, 0.72)',
                backdropFilter: 'blur(64px)',
                boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                border: '1px solid rgba(255, 255, 255, 0.5)',
                filter: 'drop-shadow(0 8px 21px rgba(233, 152, 171, 0.08))'
              }}
            >
              {/* Time Remaining */}
              <div 
                className="rounded-2xl p-6 mb-6 text-center"
                style={{
                  background: 'radial-gradient(143.86% 887.35% at -10.97% -22.81%, rgba(252, 184, 0, 0.15) 0%, rgba(241, 71, 5, 0.1) 100%)',
                  backdropFilter: 'blur(20px)'
                }}
              >
                <div className="flex items-center justify-center gap-2 mb-3">
                  <Clock className="w-5 h-5" style={{ color: '#F14705' }} />
                  <span className="font-bold" style={{ color: '#F14705' }}>Time Remaining</span>
                </div>
                <div className="grid grid-cols-3 gap-3">
                  {[
                    { value: timeRemaining.hours, label: 'Hours' },
                    { value: timeRemaining.minutes, label: 'Minutes' },
                    { value: timeRemaining.seconds, label: 'Seconds' }
                  ].map((time, idx) => (
                    <div 
                      key={idx}
                      className="rounded-xl p-3"
                      style={{
                        background: 'rgba(255, 255, 255, 0.8)',
                        backdropFilter: 'blur(20px)'
                      }}
                    >
                      <div className="text-2xl font-bold" style={{ color: '#F14705' }}>
                        {time.value.toString().padStart(2, '0')}
                      </div>
                      <div className="text-xs text-gray-500">{time.label}</div>
                    </div>
                  ))}
                </div>
              </div>

              {/* Current Bid */}
              <div className="mb-6">
                <div className="text-sm text-gray-600 mb-1">Current Bid</div>
                <div className="text-4xl font-bold mb-1" style={{ color: '#F14705' }}>
                  ৳{currentBid.toLocaleString()}
                </div>
                <div className="flex items-center gap-2">
                  <TrendingUp className="w-4 h-4 text-green-500" />
                  <span className="text-sm text-green-600 font-semibold">45 bids placed</span>
                </div>
              </div>

              {/* Minimum Bid */}
              <div 
                className="p-4 rounded-xl mb-6"
                style={{
                  background: 'rgba(255, 255, 255, 0.5)',
                  backdropFilter: 'blur(20px)'
                }}
              >
                <div className="text-sm text-gray-600 mb-1">Minimum Next Bid</div>
                <div className="text-xl font-bold" style={{ color: '#222222' }}>
                  ৳{minimumBid.toLocaleString()}
                </div>
              </div>

              {/* Bid Input */}
              <div className="mb-4">
                <label className="block text-sm font-semibold mb-2">Your Bid Amount</label>
                <input
                  type="number"
                  value={bidAmount}
                  onChange={(e) => setBidAmount(e.target.value)}
                  placeholder={`Min. ৳${minimumBid.toLocaleString()}`}
                  className="w-full px-4 py-4 rounded-xl outline-none text-lg font-bold"
                  style={{
                    background: 'rgba(255, 255, 255, 0.8)',
                    backdropFilter: 'blur(20px)',
                    border: '1px solid rgba(0, 0, 0, 0.05)'
                  }}
                />
              </div>

              {/* Quick Bid Buttons */}
              <div className="grid grid-cols-3 gap-2 mb-6">
                {[500, 1000, 2000].map((amount) => (
                  <button
                    key={amount}
                    onClick={() => setBidAmount((minimumBid + amount).toString())}
                    className="py-2 rounded-xl text-sm font-semibold transition-all hover:scale-105"
                    style={{
                      background: 'rgba(255, 255, 255, 0.65)',
                      backdropFilter: 'blur(20px)',
                      border: '1px solid rgba(0, 0, 0, 0.08)'
                    }}
                  >
                    +৳{amount}
                  </button>
                ))}
              </div>

              {/* Place Bid Button */}
              <button 
                className="w-full py-4 rounded-xl font-bold text-white transition-all hover:scale-105 flex items-center justify-center gap-2 mb-4"
                style={{
                  background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #F14705 0%, #D32F2F 100%)',
                  boxShadow: '0 4px 18px rgba(241, 71, 5, 0.35)'
                }}
              >
                <Hammer className="w-5 h-5" />
                Place Bid
              </button>

              {/* Watch Auction */}
              <button 
                className="w-full py-3 rounded-xl font-semibold transition-all hover:scale-105 flex items-center justify-center gap-2"
                style={{
                  background: 'rgba(255, 255, 255, 0.65)',
                  backdropFilter: 'blur(20px)',
                  border: '1px solid rgba(0, 0, 0, 0.08)'
                }}
              >
                <Bell className="w-4 h-4" />
                Watch This Auction
              </button>

              {/* Info */}
              <div 
                className="mt-6 p-4 rounded-xl"
                style={{
                  background: 'rgba(59, 130, 246, 0.1)',
                  backdropFilter: 'blur(20px)'
                }}
              >
                <p className="text-sm text-gray-700">
                  <strong>Note:</strong> You must bid at least ৳{minimumBid.toLocaleString()}. 
                  The auction will auto-extend by 2 minutes if a bid is placed in the last 2 minutes.
                </p>
              </div>
            </div>
          </div>
        </div>

        {/* Related Auctions */}
        <div className="mt-12">
          <h2 className="text-2xl font-bold mb-6" style={{ color: '#222222' }}>More Live Auctions</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            {relatedAuctions.map((auction, idx) => (
              <div 
                key={idx}
                className="rounded-2xl overflow-hidden hover:shadow-xl transition-all cursor-pointer"
                style={{
                  background: 'rgba(255, 255, 255, 0.72)',
                  backdropFilter: 'blur(64px)',
                  boxShadow: '0 4px 18px rgba(0, 0, 0, 0.08)',
                  border: '1px solid rgba(255, 255, 255, 0.5)'
                }}
              >
                <div 
                  className="relative flex items-center justify-center p-8"
                  style={{ background: 'rgba(249, 249, 249, 0.5)' }}
                >
                  <div className="text-6xl">{auction.emoji}</div>
                  <div 
                    className="absolute top-2 left-2 px-2 py-1 rounded text-xs font-bold text-white flex items-center gap-1"
                    style={{
                      background: 'radial-gradient(117.97% 117.97% at 0% -9.38%, #F14705 0%, #D32F2F 100%)'
                    }}
                  >
                    <div className="w-1.5 h-1.5 bg-white rounded-full animate-ping" />
                    LIVE
                  </div>
                </div>
                <div className="p-4">
                  <h3 className="font-bold mb-2">{auction.name}</h3>
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-sm text-gray-500">Current Bid</span>
                    <span className="font-bold" style={{ color: '#F14705' }}>
                      ৳{auction.currentBid.toLocaleString()}
                    </span>
                  </div>
                  <div className="flex items-center justify-between">
                    <span className="text-xs text-gray-500">Ends in: {auction.ends}</span>
                    <span className="text-xs font-semibold" style={{ color: '#FCB800' }}>
                      {auction.bids} bids
                    </span>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
