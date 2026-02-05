import { useState, useEffect } from "react";
import { motion, AnimatePresence } from "motion/react";
import { MapPin, DollarSign, Tag, Phone, Mail, Calendar, Eye, TrendingUp } from "lucide-react";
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
  {
    initial: { rotateY: 90, opacity: 0, scale: 0.8 },
    animate: { rotateY: 0, opacity: 1, scale: 1 },
    exit: { rotateY: -90, opacity: 0, scale: 0.8 },
  },
  {
    initial: { x: 500, opacity: 0, rotateZ: 10 },
    animate: { x: 0, opacity: 1, rotateZ: 0 },
    exit: { x: -500, opacity: 0, rotateZ: -10 },
  },
  {
    initial: { scale: 0.3, opacity: 0, rotateZ: -45 },
    animate: { scale: 1, opacity: 1, rotateZ: 0 },
    exit: { scale: 1.5, opacity: 0, rotateZ: 45 },
  },
  {
    initial: { rotate: -180, opacity: 0, scale: 0.5 },
    animate: { rotate: 0, opacity: 1, scale: 1 },
    exit: { rotate: 180, opacity: 0, scale: 0.5 },
  },
  {
    initial: { y: -500, opacity: 0, scale: 0.8 },
    animate: { y: 0, opacity: 1, scale: 1 },
    exit: { y: 500, opacity: 0, scale: 0.8 },
  },
  {
    initial: { rotateX: 90, opacity: 0, y: 100 },
    animate: { rotateX: 0, opacity: 1, y: 0 },
    exit: { rotateX: -90, opacity: 0, y: -100 },
  },
];

export function HeroSection() {
  const [currentAdIndex, setCurrentAdIndex] = useState(0);
  const [transitionIndex, setTransitionIndex] = useState(0);
  const { colors, getTextColor, getBgColor, getBorderColor, mode } = useThemeColors();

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
    <section className="relative py-24 px-4 overflow-hidden min-h-screen flex items-center">
      {/* Animated Background */}
      <div className="absolute inset-0 mesh-gradient" />
      <motion.div 
        className={`absolute inset-0 bg-gradient-to-br ${colors.bg} opacity-30`}
        animate={{
          background: [
            `radial-gradient(circle at 0% 0%, ${colors.bg} 0%, transparent 50%)`,
            `radial-gradient(circle at 100% 100%, ${colors.bg} 0%, transparent 50%)`,
            `radial-gradient(circle at 0% 100%, ${colors.bg} 0%, transparent 50%)`,
            `radial-gradient(circle at 100% 0%, ${colors.bg} 0%, transparent 50%)`,
          ]
        }}
        transition={{ duration: 10, repeat: Infinity }}
      />
      
      <div className="max-w-7xl mx-auto relative z-10 w-full">
        <div className="grid lg:grid-cols-2 gap-16 items-center">
          {/* Left Side - Sample Ad */}
          <div className="relative h-[calc(100vh-12rem)] min-h-[700px]">
            <AnimatePresence mode="wait">
              <motion.div
                key={currentAd.id}
                initial={currentTransition.initial}
                animate={currentTransition.animate}
                exit={currentTransition.exit}
                transition={{ duration: 0.7, type: "spring", stiffness: 100 }}
                className={`${mode === "dark" ? "glass" : "glass-light"} rounded-3xl overflow-hidden h-full shadow-2xl relative group`}
                style={{
                  transformStyle: "preserve-3d",
                  perspective: "1000px",
                }}
              >
                {/* Gradient Border Effect */}
                <div className={`absolute inset-0 bg-gradient-to-r ${colors.gradient} opacity-0 group-hover:opacity-20 transition-opacity duration-500 rounded-3xl`} />
                
                {/* Grid Layout - 2x2 */}
                <div className="grid grid-rows-2 h-full relative z-10">
                  {/* Top Row */}
                  <div className="grid grid-cols-2 border-b border-white/10">
                    {/* Upper Left - Image */}
                    <div className={`bg-gradient-to-br ${colors.gradientFull} flex items-center justify-center border-r ${getBorderColor()} relative overflow-hidden group/img`}>
                      <motion.div
                        animate={{ 
                          rotate: [0, 10, -10, 0],
                          scale: [1, 1.1, 1.05, 1]
                        }}
                        transition={{ duration: 20, repeat: Infinity }}
                      >
                        <Tag className="w-24 h-24 text-white/30" />
                      </motion.div>
                      <div className="absolute top-4 right-4 px-3 py-1 bg-black/30 backdrop-blur-md rounded-full text-white text-xs">
                        Featured
                      </div>
                    </div>
                    
                    {/* Upper Right - Heading & Description */}
                    <div className="p-8 flex flex-col justify-center relative overflow-hidden">
                      <motion.div
                        initial={{ opacity: 0, y: 20 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ delay: 0.2 }}
                      >
                        <div className={`inline-block px-4 py-1.5 bg-gradient-to-r ${colors.gradientFull} rounded-full text-xs mb-4 w-fit text-white shadow-lg`}>
                          {currentAd.category}
                        </div>
                        <h3 className={`${getTextColor()} text-3xl mb-4 tracking-tight`}>
                          {currentAd.title}
                        </h3>
                        <p className={`${getTextColor("70")} text-sm leading-relaxed`}>
                          {currentAd.description}
                        </p>
                      </motion.div>
                    </div>
                  </div>

                  {/* Bottom Row */}
                  <div className="grid grid-cols-2">
                    {/* Lower Left - Details */}
                    <div className={`p-8 border-r ${getBorderColor()} flex flex-col justify-center space-y-5`}>
                      <motion.div
                        whileHover={{ scale: 1.05, x: 5 }}
                        className={`flex items-center gap-3 p-4 rounded-2xl bg-gradient-to-r ${colors.gradientFull} shadow-xl`}
                      >
                        <DollarSign className="w-6 h-6 text-white" />
                        <span className="text-2xl text-white tracking-tight">{currentAd.price}</span>
                      </motion.div>
                      
                      <motion.div 
                        whileHover={{ x: 5 }}
                        className={`flex items-center gap-3 ${getTextColor("60")} p-3 rounded-xl ${getBgColor("5")} transition-all`}
                      >
                        <MapPin className="w-5 h-5" />
                        <span className="text-sm">{currentAd.location}</span>
                      </motion.div>
                      
                      <motion.div 
                        whileHover={{ x: 5 }}
                        className={`flex items-center gap-3 ${getTextColor("60")} p-3 rounded-xl ${getBgColor("5")} transition-all`}
                      >
                        <Calendar className="w-5 h-5" />
                        <span className="text-sm">{currentAd.postedDate}</span>
                      </motion.div>
                      
                      <motion.div 
                        whileHover={{ x: 5 }}
                        className={`flex items-center gap-3 ${colors.text} p-3 rounded-xl ${colors.bg} transition-all`}
                      >
                        <Eye className="w-5 h-5" />
                        <div className="flex items-center gap-2">
                          <span className="text-sm">{currentAd.views} views</span>
                          <TrendingUp className="w-4 h-4" />
                        </div>
                      </motion.div>
                    </div>
                    
                    {/* Lower Right - Contact Info */}
                    <div className="p-8 flex flex-col justify-center space-y-5">
                      <div>
                        <h4 className={`${getTextColor()} text-lg mb-2 tracking-tight`}>Contact Seller</h4>
                        <div className={`h-1 w-16 bg-gradient-to-r ${colors.gradientFull} rounded-full`} />
                      </div>
                      
                      <div className={`${getTextColor("70")} p-3 rounded-xl ${getBgColor("5")}`}>
                        <p className="text-sm">{currentAd.seller}</p>
                      </div>
                      
                      <motion.div 
                        whileHover={{ x: 5 }}
                        className={`flex items-start gap-3 ${getTextColor("60")} text-sm p-3 rounded-xl ${getBgColor("5")} transition-all cursor-pointer`}
                      >
                        <Phone className="w-5 h-5 mt-0.5" />
                        <span>{currentAd.phone}</span>
                      </motion.div>
                      
                      <motion.div 
                        whileHover={{ x: 5 }}
                        className={`flex items-start gap-3 ${getTextColor("60")} text-sm p-3 rounded-xl ${getBgColor("5")} transition-all cursor-pointer`}
                      >
                        <Mail className="w-5 h-5 mt-0.5" />
                        <span className="break-all">{currentAd.email}</span>
                      </motion.div>
                    </div>
                  </div>
                </div>
              </motion.div>
            </AnimatePresence>

            {/* Indicators */}
            <div className="flex justify-center gap-3 mt-8">
              {sampleAds.map((_, index) => (
                <motion.button
                  key={index}
                  whileHover={{ scale: 1.2 }}
                  whileTap={{ scale: 0.9 }}
                  onClick={() => {
                    setCurrentAdIndex(index);
                    setTransitionIndex(Math.floor(Math.random() * transitions.length));
                  }}
                  className={`h-2 rounded-full transition-all duration-300 ${
                    index === currentAdIndex
                      ? `bg-gradient-to-r ${colors.gradientFull} w-12 shadow-lg`
                      : `${getBgColor("20")} hover:${getBgColor("40")} w-2`
                  }`}
                />
              ))}
            </div>
          </div>

          {/* Right Side - Text */}
          <div className="text-center lg:text-left flex flex-col justify-center h-full space-y-8">
            <motion.div
              initial={{ opacity: 0, y: 30 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.8 }}
            >
              <h1 className={`${getTextColor()} text-6xl lg:text-7xl xl:text-8xl mb-8 tracking-tight leading-tight`}>
                Give your ads a{" "}
                <span className={`text-transparent bg-clip-text bg-gradient-to-r ${colors.gradient} relative inline-block`}>
                  permanent Nest
                  <motion.div
                    className={`absolute -bottom-2 left-0 right-0 h-1 bg-gradient-to-r ${colors.gradientFull} rounded-full`}
                    initial={{ scaleX: 0 }}
                    animate={{ scaleX: 1 }}
                    transition={{ delay: 1, duration: 0.8 }}
                  />
                </span>
              </h1>
            </motion.div>
            
            <motion.p
              initial={{ opacity: 0, y: 30 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ delay: 0.3, duration: 0.8 }}
              className={`${getTextColor("60")} text-2xl leading-relaxed`}
            >
              Easy to reply anytime.
            </motion.p>

            <motion.div
              initial={{ opacity: 0, y: 30 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ delay: 0.6, duration: 0.8 }}
              className="flex flex-wrap gap-4 justify-center lg:justify-start"
            >
              <motion.div 
                whileHover={{ scale: 1.05, y: -5 }}
                className={`px-6 py-4 ${mode === "dark" ? "glass" : "glass-light"} rounded-2xl`}
              >
                <div className={`text-3xl ${colors.text} mb-1`}>10K+</div>
                <div className={`text-sm ${getTextColor("60")}`}>Active Ads</div>
              </motion.div>
              <motion.div 
                whileHover={{ scale: 1.05, y: -5 }}
                className={`px-6 py-4 ${mode === "dark" ? "glass" : "glass-light"} rounded-2xl`}
              >
                <div className={`text-3xl ${colors.text} mb-1`}>50K+</div>
                <div className={`text-sm ${getTextColor("60")}`}>Happy Users</div>
              </motion.div>
              <motion.div 
                whileHover={{ scale: 1.05, y: -5 }}
                className={`px-6 py-4 ${mode === "dark" ? "glass" : "glass-light"} rounded-2xl`}
              >
                <div className={`text-3xl ${colors.text} mb-1`}>24/7</div>
                <div className={`text-sm ${getTextColor("60")}`}>Support</div>
              </motion.div>
            </motion.div>
          </div>
        </div>
      </div>
    </section>
  );
}
