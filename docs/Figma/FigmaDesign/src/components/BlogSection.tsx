import { useRef } from "react";
import { BlogCard } from "./BlogCard";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { Button } from "./ui/button";
import { useThemeColors } from "../hooks/useThemeColors";
import { motion } from "framer-motion";

const blogs = [
  {
    id: 1,
    title: "Top 10 Tips for Selling Your Car Online",
    excerpt: "Discover the best strategies to get maximum value when selling your vehicle through classified ads. Learn about pricing, photography, and more...",
    content: "When selling your car online, presentation is everything. Start by thoroughly cleaning both the interior and exterior. Take high-quality photos from multiple angles during daylight hours. Research similar listings to price competitively. Be honest about any issues or defects. Respond promptly to inquiries and be prepared to negotiate. Include all relevant details like mileage, service history, and features.",
    date: "Nov 25, 2025",
    category: "Guides",
    author: "Michael Chen",
    views: "2.3K",
    comments: "45",
  },
  {
    id: 2,
    title: "How to Spot Scams in Online Classifieds",
    excerpt: "Stay safe while buying and selling online. Learn the red flags and protective measures to ensure secure transactions...",
    content: "Protecting yourself from scams is crucial in online marketplaces. Always meet in public places for transactions. Never send money before seeing the item. Be wary of prices that seem too good to be true. Verify seller identity through multiple channels. Use secure payment methods that offer buyer protection. Trust your instincts - if something feels off, walk away.",
    date: "Nov 23, 2025",
    category: "Safety",
    author: "Sarah Johnson",
    views: "3.1K",
    comments: "67",
  },
  {
    id: 3,
    title: "Real Estate Listing Best Practices",
    excerpt: "Make your property stand out with professional photos, compelling descriptions, and strategic pricing. Our complete guide...",
    content: "Creating an effective real estate listing requires attention to detail. Hire a professional photographer or learn basic photography skills. Write compelling descriptions that highlight unique features. Include floor plans and virtual tours when possible. Price strategically based on market analysis. Update your listing regularly to maintain visibility. Respond quickly to inquiries and be flexible with showing times.",
    date: "Nov 20, 2025",
    category: "Real Estate",
    author: "David Martinez",
    views: "1.8K",
    comments: "32",
  },
  {
    id: 4,
    title: "Photography Tips for Better Ad Listings",
    excerpt: "Great photos can make or break your listing. Learn lighting, angles, and editing techniques to showcase your items...",
    content: "Photography is the first impression buyers have of your item. Use natural lighting whenever possible - golden hour provides the best results. Clean and stage your items before shooting. Use multiple angles to show all important features. Keep backgrounds simple and uncluttered. Use a tripod for sharp, professional-looking images. Basic editing can enhance colors and brightness without being misleading.",
    date: "Nov 18, 2025",
    category: "Tips",
    author: "Emily Rodriguez",
    views: "2.7K",
    comments: "51",
  },
  {
    id: 5,
    title: "Understanding Pricing Strategies",
    excerpt: "Price too high and nobody bites, too low and you lose money. Find the sweet spot with our pricing guide...",
    content: "Pricing strategy can make or break your sale. Research comparable listings in your area to understand market rates. Consider the condition, age, and demand for your item. Price slightly higher to leave room for negotiation. Be prepared to adjust based on market response. Factor in any unique features or recent improvements. Monitor your competition and adjust accordingly. Sometimes a fair price sells faster than a bargain.",
    date: "Nov 15, 2025",
    category: "Guides",
    author: "James Wilson",
    views: "1.5K",
    comments: "28",
  },
];

export function BlogSection() {
  const scrollRef = useRef<HTMLDivElement>(null);
  const { colors, getTextColor, getBgColor, getBorderColor, mode } = useThemeColors();

  const scroll = (direction: "left" | "right") => {
    if (scrollRef.current) {
      const scrollAmount = 420;
      scrollRef.current.scrollBy({
        left: direction === "left" ? -scrollAmount : scrollAmount,
        behavior: "smooth",
      });
    }
  };

  return (
    <section className="py-32 px-4 relative overflow-hidden">
      {/* Animated Background */}
      <div className="absolute inset-0 mesh-gradient opacity-50" />
      <motion.div 
        className={`absolute top-0 right-0 w-96 h-96 bg-gradient-to-r ${colors.gradientFull} rounded-full opacity-10 blur-3xl`}
        animate={{
          scale: [1, 1.2, 1],
          x: [0, 50, 0],
          y: [0, 30, 0],
        }}
        transition={{ duration: 8, repeat: Infinity }}
      />
      <motion.div 
        className={`absolute bottom-0 left-0 w-96 h-96 bg-gradient-to-r ${colors.gradientFull} rounded-full opacity-10 blur-3xl`}
        animate={{
          scale: [1, 1.3, 1],
          x: [0, -50, 0],
          y: [0, -30, 0],
        }}
        transition={{ duration: 10, repeat: Infinity }}
      />
      
      <div className="max-w-7xl mx-auto relative z-10">
        <div className="flex items-center justify-between mb-12">
          <motion.div
            initial={{ opacity: 0, x: -30 }}
            whileInView={{ opacity: 1, x: 0 }}
            viewport={{ once: true }}
          >
            <h2 className={`${getTextColor()} text-5xl lg:text-6xl tracking-tight mb-2`}>
              Latest from Our Blog
            </h2>
            <div className={`h-1.5 w-32 bg-gradient-to-r ${colors.gradientFull} rounded-full`} />
          </motion.div>
          <div className="flex gap-3">
            <motion.div whileHover={{ scale: 1.1 }} whileTap={{ scale: 0.9 }}>
              <Button
                variant="outline"
                size="icon"
                onClick={() => scroll("left")}
                className={`${getBorderColor()} ${mode === "dark" ? "glass" : "glass-light"} hover:${getBgColor("20")} w-12 h-12 rounded-xl transition-all`}
              >
                <ChevronLeft className="w-6 h-6" />
              </Button>
            </motion.div>
            <motion.div whileHover={{ scale: 1.1 }} whileTap={{ scale: 0.9 }}>
              <Button
                variant="outline"
                size="icon"
                onClick={() => scroll("right")}
                className={`${getBorderColor()} ${mode === "dark" ? "glass" : "glass-light"} hover:${getBgColor("20")} w-12 h-12 rounded-xl transition-all`}
              >
                <ChevronRight className="w-6 h-6" />
              </Button>
            </motion.div>
          </div>
        </div>

        <div
          ref={scrollRef}
          className="flex gap-8 overflow-x-auto pb-8 snap-x snap-mandatory"
          style={{ scrollbarWidth: "none", msOverflowStyle: "none" }}
        >
          {blogs.map((blog, index) => (
            <motion.div
              key={blog.id}
              initial={{ opacity: 0, y: 50 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true }}
              transition={{ delay: index * 0.1 }}
              className="snap-center"
            >
              <BlogCard {...blog} />
            </motion.div>
          ))}
        </div>
      </div>
    </section>
  );
}