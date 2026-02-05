import { motion } from "motion/react";
import { MapPin, DollarSign, Clock } from "lucide-react";
import { useThemeColors } from "../hooks/useThemeColors";

interface AdCardProps {
  title: string;
  price: string;
  location: string;
  category: string;
  postedDate: string;
}

export function AdCard({ title, price, location, category, postedDate }: AdCardProps) {
  const { colors, getTextColor, getBgColor, getBorderColor } = useThemeColors();

  return (
    <motion.div
      whileHover={{ y: -5 }}
      className={`bg-gradient-to-br ${getBgColor()} ${getBgColor("5")} rounded-xl border ${getBorderColor()} overflow-hidden backdrop-blur-sm cursor-pointer`}
    >
      <div className={`aspect-video bg-gradient-to-br ${colors.bg} flex items-center justify-center`}>
        <span className={`${getTextColor("40")} text-sm`}>{category}</span>
      </div>
      <div className="p-4">
        <div className={`inline-block px-2 py-1 ${colors.bg} ${colors.text} rounded text-xs mb-2`}>
          {category}
        </div>
        <h3 className={`${getTextColor()} mb-3 line-clamp-2`}>{title}</h3>
        <div className="space-y-2 text-sm">
          <div className={`flex items-center gap-2 ${colors.text}`}>
            <DollarSign className="w-4 h-4" />
            <span>{price}</span>
          </div>
          <div className={`flex items-center gap-2 ${getTextColor("60")}`}>
            <MapPin className="w-4 h-4" />
            <span className="truncate">{location}</span>
          </div>
          <div className={`flex items-center gap-2 ${getTextColor("40")}`}>
            <Clock className="w-4 h-4" />
            <span>{postedDate}</span>
          </div>
        </div>
      </div>
    </motion.div>
  );
}