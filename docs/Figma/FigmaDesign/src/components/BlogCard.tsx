import { motion } from "motion/react";
import { Clock, User, Eye, MessageCircle, ArrowUpRight } from "lucide-react";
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
  const { colors, getTextColor, getBgColor, getBorderColor, mode } = useThemeColors();

  return (
    <motion.div
      whileHover={{ y: -10, scale: 1.02 }}
      transition={{ type: "spring", stiffness: 300 }}
      className={`min-w-[380px] max-w-[420px] h-[calc(100vh-16rem)] min-h-[700px] ${mode === "dark" ? "glass" : "glass-light"} rounded-3xl backdrop-blur-xl cursor-pointer flex flex-col overflow-hidden shadow-2xl relative group`}
    >
      {/* Gradient Border Effect on Hover */}
      <motion.div 
        className={`absolute inset-0 bg-gradient-to-r ${colors.gradient} opacity-0 group-hover:opacity-20 transition-opacity duration-500 rounded-3xl`}
      />
      
      {/* Header with category */}
      <div className={`bg-gradient-to-r ${colors.gradientFull} p-6 relative overflow-hidden`}>
        <motion.div
          className="absolute inset-0 opacity-20"
          animate={{
            background: [
              "radial-gradient(circle at 0% 0%, rgba(255,255,255,0.3) 0%, transparent 50%)",
              "radial-gradient(circle at 100% 100%, rgba(255,255,255,0.3) 0%, transparent 50%)",
              "radial-gradient(circle at 0% 0%, rgba(255,255,255,0.3) 0%, transparent 50%)",
            ]
          }}
          transition={{ duration: 5, repeat: Infinity }}
        />
        <div className="flex items-center justify-between relative z-10">
          <span className="text-white tracking-wide">{category}</span>
          <div className="flex items-center gap-4 text-white/90 text-sm">
            <motion.div 
              whileHover={{ scale: 1.1 }}
              className="flex items-center gap-1.5 bg-white/20 px-3 py-1 rounded-full backdrop-blur-sm"
            >
              <Eye className="w-4 h-4" />
              <span>{views}</span>
            </motion.div>
            <motion.div 
              whileHover={{ scale: 1.1 }}
              className="flex items-center gap-1.5 bg-white/20 px-3 py-1 rounded-full backdrop-blur-sm"
            >
              <MessageCircle className="w-4 h-4" />
              <span>{comments}</span>
            </motion.div>
          </div>
        </div>
      </div>

      {/* Content */}
      <div className="flex-1 p-8 flex flex-col overflow-hidden relative z-10">
        <motion.h3 
          className={`${getTextColor()} text-3xl mb-6 line-clamp-2 tracking-tight leading-tight`}
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
        >
          {title}
        </motion.h3>
        
        <div className="flex-1 overflow-y-auto space-y-4 mb-6 pr-2 custom-scrollbar">
          <motion.p 
            className={`${getTextColor("80")} leading-relaxed`}
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ delay: 0.1 }}
          >
            {excerpt}
          </motion.p>
          <motion.p 
            className={`${getTextColor("60")} text-sm leading-relaxed`}
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ delay: 0.2 }}
          >
            {content}
          </motion.p>
        </div>

        {/* Read More Button */}
        <motion.button
          whileHover={{ scale: 1.02, x: 5 }}
          whileTap={{ scale: 0.98 }}
          className={`flex items-center gap-2 px-6 py-3 bg-gradient-to-r ${colors.gradientFull} text-white rounded-xl shadow-lg mb-6 group/btn`}
        >
          <span>Read Full Article</span>
          <ArrowUpRight className="w-5 h-5 group-hover/btn:translate-x-1 group-hover/btn:-translate-y-1 transition-transform" />
        </motion.button>

        {/* Footer */}
        <div className={`pt-6 border-t ${getBorderColor()} space-y-3`}>
          <motion.div 
            whileHover={{ x: 5 }}
            className={`flex items-center gap-3 ${getTextColor("70")} p-3 rounded-xl ${getBgColor("5")} transition-all`}
          >
            <User className="w-5 h-5" />
            <span>{author}</span>
          </motion.div>
          <motion.div 
            whileHover={{ x: 5 }}
            className={`flex items-center gap-3 ${getTextColor("50")} p-3 rounded-xl ${getBgColor("5")} transition-all`}
          >
            <Clock className="w-5 h-5" />
            <span>{date}</span>
          </motion.div>
        </div>
      </div>

      {/* Floating decoration */}
      <div className={`absolute bottom-4 right-4 w-20 h-20 bg-gradient-to-r ${colors.gradientFull} rounded-full opacity-10 blur-2xl group-hover:opacity-20 transition-opacity`} />
    </motion.div>
  );
}
