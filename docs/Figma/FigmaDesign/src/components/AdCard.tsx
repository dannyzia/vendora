import { motion } from "motion/react";
import { MapPin, DollarSign, Clock, Tag } from "lucide-react";
import { useThemeColors } from "../hooks/useThemeColors";

interface AdCardProps {
  title: string;
  price: string;
  location: string;
  category: string;
  postedDate: string;
}

export function AdCard({ title, price, location, category, postedDate }: AdCardProps) {
  const { colors, getTextColor, getBgColor, getBorderColor, mode } = useThemeColors();

  return (
    <motion.div
      whileHover={{ y: -8, scale: 1.02 }}
      transition={{ type: "spring", stiffness: 300 }}
      className={`${mode === "dark" ? "glass" : "glass-light"} rounded-2xl overflow-hidden backdrop-blur-xl cursor-pointer shadow-xl relative group`}
    >
      {/* Gradient Border Effect on Hover */}
      <motion.div 
        className={`absolute inset-0 bg-gradient-to-r ${colors.gradient} opacity-0 group-hover:opacity-20 transition-opacity duration-500 rounded-2xl`}
      />
      
      {/* Image Area */}
      <div className={`aspect-video bg-gradient-to-br ${colors.gradientFull} flex items-center justify-center relative overflow-hidden`}>
        <motion.div
          animate={{ 
            rotate: [0, 5, -5, 0],
            scale: [1, 1.05, 1]
          }}
          transition={{ duration: 10, repeat: Infinity }}
        >
          <Tag className="w-16 h-16 text-white/40" />
        </motion.div>
        
        {/* Category Badge */}
        <div className="absolute top-3 left-3 px-3 py-1.5 bg-black/40 backdrop-blur-md rounded-full text-white text-xs">
          {category}
        </div>
        
        {/* Floating orb decoration */}
        <div className="absolute bottom-0 right-0 w-32 h-32 bg-white/20 rounded-full blur-2xl" />
      </div>
      
      {/* Content */}
      <div className="p-5 relative z-10">
        <div className={`inline-block px-3 py-1 bg-gradient-to-r ${colors.gradientFull} text-white rounded-lg text-xs mb-3 shadow-lg`}>
          {category}
        </div>
        
        <h3 className={`${getTextColor()} mb-4 line-clamp-2 text-lg tracking-tight leading-snug`}>
          {title}
        </h3>
        
        <div className="space-y-2.5">
          <motion.div 
            whileHover={{ x: 5, scale: 1.02 }}
            className={`flex items-center gap-3 ${colors.text} p-3 rounded-xl bg-gradient-to-r ${colors.bg} shadow-sm`}
          >
            <DollarSign className="w-5 h-5" />
            <span className="tracking-tight">{price}</span>
          </motion.div>
          
          <motion.div 
            whileHover={{ x: 5 }}
            className={`flex items-center gap-3 ${getTextColor("60")} p-3 rounded-xl ${getBgColor("5")} transition-all`}
          >
            <MapPin className="w-4 h-4" />
            <span className="truncate text-sm">{location}</span>
          </motion.div>
          
          <motion.div 
            whileHover={{ x: 5 }}
            className={`flex items-center gap-3 ${getTextColor("40")} p-3 rounded-xl ${getBgColor("5")} transition-all`}
          >
            <Clock className="w-4 h-4" />
            <span className="text-sm">{postedDate}</span>
          </motion.div>
        </div>
      </div>
      
      {/* Bottom glow */}
      <div className={`absolute bottom-0 left-0 right-0 h-20 bg-gradient-to-t ${colors.bg} opacity-0 group-hover:opacity-30 transition-opacity blur-xl`} />
    </motion.div>
  );
}
