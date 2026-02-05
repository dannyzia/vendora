import { motion } from "motion/react";
import { Clock, User, Eye, MessageCircle } from "lucide-react";
import { useThemeColors } from "../hooks/useThemeColors";

interface BlogCardProps {
  title: string;
  excerpt: string;
  content: string;
  date: string;
  category: string;
  author: string;
  views: string;
  comments: string;
}

export function BlogCard({ title, excerpt, content, date, category, author, views, comments }: BlogCardProps) {
  const { colors, getTextColor, getBgColor, getBorderColor } = useThemeColors();

  return (
    <motion.div
      whileHover={{ y: -5 }}
      className={`min-w-[350px] max-w-[400px] h-[calc(100vh-16rem)] min-h-[600px] bg-gradient-to-br ${getBgColor()} ${getBgColor("5")} rounded-xl border ${getBorderColor()} backdrop-blur-sm cursor-pointer flex flex-col overflow-hidden`}
    >
      {/* Header with category */}
      <div className={`bg-gradient-to-r ${colors.gradientFull} p-4`}>
        <div className="flex items-center justify-between">
          <span className="text-white text-sm">{category}</span>
          <div className="flex items-center gap-3 text-white/80 text-xs">
            <div className="flex items-center gap-1">
              <Eye className="w-3 h-3" />
              <span>{views}</span>
            </div>
            <div className="flex items-center gap-1">
              <MessageCircle className="w-3 h-3" />
              <span>{comments}</span>
            </div>
          </div>
        </div>
      </div>

      {/* Content */}
      <div className="flex-1 p-6 flex flex-col overflow-hidden">
        <h3 className={`${getTextColor()} text-2xl mb-4 line-clamp-2`}>{title}</h3>
        
        <div className="flex-1 overflow-y-auto space-y-4 mb-4">
          <p className={`${getTextColor("70")} leading-relaxed`}>
            {excerpt}
          </p>
          <p className={`${getTextColor("60")} text-sm leading-relaxed`}>
            {content}
          </p>
        </div>

        {/* Footer */}
        <div className={`pt-4 border-t ${getBorderColor()} space-y-2`}>
          <div className={`flex items-center gap-2 ${getTextColor("60")} text-sm`}>
            <User className="w-4 h-4" />
            <span>{author}</span>
          </div>
          <div className={`flex items-center gap-2 ${getTextColor("40")} text-sm`}>
            <Clock className="w-4 h-4" />
            <span>{date}</span>
          </div>
        </div>
      </div>
    </motion.div>
  );
}
