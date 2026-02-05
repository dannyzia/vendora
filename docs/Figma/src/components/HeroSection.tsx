import { useState, useEffect } from "react";
import { motion, AnimatePresence } from "motion/react";
import { MapPin, DollarSign, Tag, Phone, Mail, Calendar, Eye } from "lucide-react";
import { useThemeColors } from "../hooks/useThemeColors";

const sampleAds = [
  {
    id: 1,
    category: "Electronics",
    title: "iPhone 15 Pro Max",
    description: "Like new condition, barely used for 2 months. Comes with original box and all accessories.",
    price: "$999",
    location: "New York, NY",
    postedDate: "2 days ago",
    views: "342",
    seller: "John Doe",
    phone: "+1 (555) 123-4567",
    email: "john@example.com",
  },
  {
    id: 2,
    category: "Real Estate",
    title: "Modern 2BR Apartment",
    description: "Beautiful downtown apartment with stunning city views, modern amenities, and great location.",
    price: "$2,500/mo",
    location: "San Francisco, CA",
    postedDate: "1 day ago",
    views: "789",
    seller: "Jane Smith",
    phone: "+1 (555) 987-6543",
    email: "jane@example.com",
  },
  {
    id: 3,
    category: "Vehicles",
    title: "2022 Tesla Model 3",
    description: "Low mileage, excellent condition. Full self-driving capability, premium interior, all maintenance records.",
    price: "$35,000",
    location: "Los Angeles, CA",
    postedDate: "3 days ago",
    views: "1.2K",
    seller: "Mike Johnson",
    phone: "+1 (555) 246-8135",
    email: "mike@example.com",
  },
  {
    id: 4,
    category: "Furniture",
    title: "Designer Sofa Set",
    description: "Premium Italian leather sofa set, barely used. Includes 3-seater, 2-seater, and ottoman.",
    price: "$800",
    location: "Chicago, IL",
    postedDate: "4 days ago",
    views: "456",
    seller: "Sarah Williams",
    phone: "+1 (555) 369-2580",
    email: "sarah@example.com",
  },
];

const transitions = [
  // Flip
  {
    initial: { rotateY: 90, opacity: 0 },
    animate: { rotateY: 0, opacity: 1 },
    exit: { rotateY: -90, opacity: 0 },
  },
  // Slide from right
  {
    initial: { x: 300, opacity: 0 },
    animate: { x: 0, opacity: 1 },
    exit: { x: -300, opacity: 0 },
  },
  // Zoom in
  {
    initial: { scale: 0.5, opacity: 0 },
    animate: { scale: 1, opacity: 1 },
    exit: { scale: 1.5, opacity: 0 },
  },
  // Rotate and fade
  {
    initial: { rotate: -180, opacity: 0 },
    animate: { rotate: 0, opacity: 1 },
    exit: { rotate: 180, opacity: 0 },
  },
  // Slide from top
  {
    initial: { y: -300, opacity: 0 },
    animate: { y: 0, opacity: 1 },
    exit: { y: 300, opacity: 0 },
  },
  // 3D flip horizontal
  {
    initial: { rotateX: 90, opacity: 0 },
    animate: { rotateX: 0, opacity: 1 },
    exit: { rotateX: -90, opacity: 0 },
  },
];

export function HeroSection() {
  const [currentAdIndex, setCurrentAdIndex] = useState(0);
  const [transitionIndex, setTransitionIndex] = useState(0);
  const { colors, getTextColor, getBgColor, getBorderColor } = useThemeColors();

  useEffect(() => {
    const interval = setInterval(() => {
      setCurrentAdIndex((prev) => (prev + 1) % sampleAds.length);
      setTransitionIndex(Math.floor(Math.random() * transitions.length));
    }, 5000);

    return () => clearInterval(interval);
  }, []);

  const currentAd = sampleAds[currentAdIndex];
  const currentTransition = transitions[transitionIndex];

  return (
    <section className="relative py-12 px-4 overflow-hidden">
      {/* Background gradient */}
      <div className={`absolute inset-0 bg-gradient-to-b ${colors.bg} to-transparent`} />
      
      <div className="max-w-7xl mx-auto relative z-10">
        <div className="grid md:grid-cols-2 gap-12 items-start">
          {/* Left Side - Sample Ad */}
          <div className="relative h-[calc(100vh-12rem)] min-h-[600px]">
            <AnimatePresence mode="wait">
              <motion.div
                key={currentAd.id}
                initial={currentTransition.initial}
                animate={currentTransition.animate}
                exit={currentTransition.exit}
                transition={{ duration: 0.6 }}
                className={`bg-gradient-to-br ${getBgColor()} ${getBgColor("5")} rounded-2xl border ${getBorderColor()} overflow-hidden backdrop-blur-sm h-full`}
              >
                {/* Grid Layout - 2x2 */}
                <div className="grid grid-rows-2 h-full">
                  {/* Top Row */}
                  <div className="grid grid-cols-2 border-b border-white/10">
                    {/* Upper Left - Image */}
                    <div className={`bg-gradient-to-br ${colors.bg} flex items-center justify-center border-r ${getBorderColor()}`}>
                      <Tag className={`w-20 h-20 ${colors.text} opacity-40`} />
                    </div>
                    
                    {/* Upper Right - Heading & Description */}
                    <div className="p-6 flex flex-col justify-center">
                      <div className={`inline-block px-3 py-1 ${colors.bg} ${colors.text} rounded-full text-xs mb-3 w-fit`}>
                        {currentAd.category}
                      </div>
                      <h3 className={`${getTextColor()} text-2xl mb-3`}>{currentAd.title}</h3>
                      <p className={`${getTextColor("70")} text-sm leading-relaxed`}>
                        {currentAd.description}
                      </p>
                    </div>
                  </div>

                  {/* Bottom Row */}
                  <div className="grid grid-cols-2">
                    {/* Lower Left - Details */}
                    <div className={`p-6 border-r ${getBorderColor()} flex flex-col justify-center space-y-4`}>
                      <div>
                        <div className={`flex items-center gap-2 ${colors.text} mb-2`}>
                          <DollarSign className="w-5 h-5" />
                          <span className="text-xl">{currentAd.price}</span>
                        </div>
                      </div>
                      
                      <div className={`flex items-center gap-2 ${getTextColor("60")}`}>
                        <MapPin className="w-4 h-4" />
                        <span className="text-sm">{currentAd.location}</span>
                      </div>
                      
                      <div className={`flex items-center gap-2 ${getTextColor("60")}`}>
                        <Calendar className="w-4 h-4" />
                        <span className="text-sm">{currentAd.postedDate}</span>
                      </div>
                      
                      <div className={`flex items-center gap-2 ${getTextColor("60")}`}>
                        <Eye className="w-4 h-4" />
                        <span className="text-sm">{currentAd.views} views</span>
                      </div>
                    </div>
                    
                    {/* Lower Right - Contact Info */}
                    <div className="p-6 flex flex-col justify-center space-y-4">
                      <div>
                        <h4 className={`${getTextColor()} mb-3`}>Contact Seller</h4>
                      </div>
                      
                      <div className={`${getTextColor("70")} text-sm`}>
                        <p className="mb-1">{currentAd.seller}</p>
                      </div>
                      
                      <div className={`flex items-start gap-2 ${getTextColor("60")} text-sm`}>
                        <Phone className="w-4 h-4 mt-0.5" />
                        <span>{currentAd.phone}</span>
                      </div>
                      
                      <div className={`flex items-start gap-2 ${getTextColor("60")} text-sm`}>
                        <Mail className="w-4 h-4 mt-0.5" />
                        <span className="break-all">{currentAd.email}</span>
                      </div>
                    </div>
                  </div>
                </div>
              </motion.div>
            </AnimatePresence>

            {/* Indicators */}
            <div className="flex justify-center gap-2 mt-6">
              {sampleAds.map((_, index) => (
                <button
                  key={index}
                  onClick={() => {
                    setCurrentAdIndex(index);
                    setTransitionIndex(Math.floor(Math.random() * transitions.length));
                  }}
                  className={`h-2 rounded-full transition-all ${
                    index === currentAdIndex
                      ? `bg-gradient-to-r ${colors.gradientFull} w-8`
                      : `${getBgColor("20")} hover:${getBgColor("40")} w-2`
                  }`}
                />
              ))}
            </div>
          </div>

          {/* Right Side - Text */}
          <div className="text-center md:text-left flex flex-col justify-center h-full">
            <motion.h1
              initial={{ opacity: 0, y: 20 }}
              animate={{ opacity: 1, y: 0 }}
              className={`${getTextColor()} text-5xl md:text-6xl mb-6`}
            >
              Give your ads a{" "}
              <span className={`text-transparent bg-clip-text bg-gradient-to-r ${colors.gradient}`}>
                permanent Nest
              </span>
            </motion.h1>
            <motion.p
              initial={{ opacity: 0, y: 20 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ delay: 0.2 }}
              className={`${getTextColor("60")} text-xl`}
            >
              Easy to reply anytime.
            </motion.p>
          </div>
        </div>
      </div>
    </section>
  );
}
