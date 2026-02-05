import { useState } from "react";
import { AdCard } from "./AdCard";
import { Search, SlidersHorizontal, Sparkles } from "lucide-react";
import { Input } from "./ui/input";
import { Button } from "./ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "./ui/select";
import { useThemeColors } from "../hooks/useThemeColors";
import { motion } from "framer-motion";

// Mock data for ads
const generateMockAds = () => {
  const categories = ["Electronics", "Real Estate", "Vehicles", "Furniture", "Services", "Jobs"];
  const cities = ["New York, NY", "Los Angeles, CA", "Chicago, IL", "Houston, TX", "Phoenix, AZ"];
  const titles = [
    "iPhone 15 Pro Max",
    "Modern 2BR Apartment",
    "2022 Tesla Model 3",
    "Designer Sofa Set",
    "MacBook Pro M3",
    "Gaming PC Setup",
    "Vintage Dining Table",
    "Mountain Bike",
  ];

  return Array.from({ length: 24 }, (_, i) => ({
    id: i + 1,
    title: `${titles[i % titles.length]} - ${i + 1}`,
    price: `$${Math.floor(Math.random() * 5000 + 100)}`,
    location: cities[Math.floor(Math.random() * cities.length)],
    category: categories[Math.floor(Math.random() * categories.length)],
    postedDate: `${Math.floor(Math.random() * 7 + 1)} days ago`,
  }));
};

export function AdsSection() {
  const [searchTerm, setSearchTerm] = useState("");
  const [category, setCategory] = useState("all");
  const [country, setCountry] = useState("all");
  const [state, setState] = useState("all");
  const [city, setCity] = useState("all");
  const [sortBy, setSortBy] = useState("date");
  const [showFilters, setShowFilters] = useState(false);

  const { colors, getTextColor, getBgColor, getBorderColor, mode } = useThemeColors();
  const ads = generateMockAds();

  return (
    <section id="ads-section" className="py-32 px-4 relative overflow-hidden">
      {/* Animated Background */}
      <div className="absolute inset-0 mesh-gradient opacity-30" />
      <motion.div 
        className={`absolute top-1/4 left-1/4 w-96 h-96 bg-gradient-to-r ${colors.gradientFull} rounded-full opacity-5 blur-3xl`}
        animate={{
          scale: [1, 1.5, 1],
          x: [0, 100, 0],
          y: [0, -50, 0],
        }}
        transition={{ duration: 15, repeat: Infinity }}
      />
      
      <div className="max-w-7xl mx-auto relative z-10">
        <motion.div
          initial={{ opacity: 0, y: 30 }}
          whileInView={{ opacity: 1, y: 0 }}
          viewport={{ once: true }}
          className="mb-16"
        >
          <div className="flex items-center gap-3 mb-4">
            <Sparkles className={`w-8 h-8 ${colors.text}`} />
            <h2 className={`${getTextColor()} text-5xl lg:text-6xl tracking-tight`}>
              Browse Ads
            </h2>
          </div>
          <div className={`h-1.5 w-40 bg-gradient-to-r ${colors.gradientFull} rounded-full`} />
        </motion.div>

        {/* Search and Filters */}
        <motion.div 
          initial={{ opacity: 0, y: 20 }}
          whileInView={{ opacity: 1, y: 0 }}
          viewport={{ once: true }}
          className="mb-12 space-y-6"
        >
          {/* Search Bar */}
          <div className="relative">
            <Search className={`absolute left-5 top-1/2 -translate-y-1/2 w-6 h-6 ${getTextColor("40")}`} />
            <Input
              type="text"
              placeholder="Search for anything..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className={`pl-16 ${mode === "dark" ? "glass" : "glass-light"} ${getBorderColor()} ${getTextColor()} placeholder:${getTextColor("40")} h-16 rounded-2xl text-lg shadow-xl`}
            />
            <motion.div whileHover={{ scale: 1.05 }} whileTap={{ scale: 0.95 }}>
              <Button
                variant="outline"
                onClick={() => setShowFilters(!showFilters)}
                className={`absolute right-3 top-1/2 -translate-y-1/2 ${getBorderColor()} bg-gradient-to-r ${colors.gradientFull} hover:opacity-90 text-white rounded-xl px-6 h-12 shadow-lg`}
              >
                <SlidersHorizontal className="w-5 h-5 mr-2" />
                Filters
              </Button>
            </motion.div>
          </div>

          {/* Filters */}
          {showFilters && (
            <motion.div 
              initial={{ opacity: 0, height: 0 }}
              animate={{ opacity: 1, height: "auto" }}
              exit={{ opacity: 0, height: 0 }}
              className={`grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 p-6 ${mode === "dark" ? "glass" : "glass-light"} rounded-2xl ${getBorderColor()} shadow-xl`}
            >
              <Select value={category} onValueChange={setCategory}>
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()} rounded-xl h-12`}>
                  <SelectValue placeholder="Category" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All Categories</SelectItem>
                  <SelectItem value="electronics">Electronics</SelectItem>
                  <SelectItem value="realestate">Real Estate</SelectItem>
                  <SelectItem value="vehicles">Vehicles</SelectItem>
                  <SelectItem value="furniture">Furniture</SelectItem>
                  <SelectItem value="services">Services</SelectItem>
                  <SelectItem value="jobs">Jobs</SelectItem>
                </SelectContent>
              </Select>

              <Select value={country} onValueChange={setCountry}>
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()} rounded-xl h-12`}>
                  <SelectValue placeholder="Country" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All Countries</SelectItem>
                  <SelectItem value="us">United States</SelectItem>
                  <SelectItem value="uk">United Kingdom</SelectItem>
                  <SelectItem value="ca">Canada</SelectItem>
                </SelectContent>
              </Select>

              <Select value={state} onValueChange={setState}>
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()} rounded-xl h-12`}>
                  <SelectValue placeholder="State" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All States</SelectItem>
                  <SelectItem value="ny">New York</SelectItem>
                  <SelectItem value="ca">California</SelectItem>
                  <SelectItem value="tx">Texas</SelectItem>
                </SelectContent>
              </Select>

              <Select value={city} onValueChange={setCity}>
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()} rounded-xl h-12`}>
                  <SelectValue placeholder="City" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All Cities</SelectItem>
                  <SelectItem value="nyc">New York City</SelectItem>
                  <SelectItem value="la">Los Angeles</SelectItem>
                  <SelectItem value="chicago">Chicago</SelectItem>
                </SelectContent>
              </Select>

              <Select value={sortBy} onValueChange={setSortBy}>
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()} rounded-xl h-12`}>
                  <SelectValue placeholder="Sort By" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="date">Sort by Date</SelectItem>
                  <SelectItem value="price-low">Price: Low to High</SelectItem>
                  <SelectItem value="price-high">Price: High to Low</SelectItem>
                </SelectContent>
              </Select>

              <motion.div whileHover={{ scale: 1.02 }} whileTap={{ scale: 0.98 }}>
                <Button
                  variant="outline"
                  onClick={() => {
                    setCategory("all");
                    setCountry("all");
                    setState("all");
                    setCity("all");
                    setSortBy("date");
                  }}
                  className={`${getBorderColor()} hover:${getBgColor("10")} rounded-xl h-12 w-full`}
                >
                  Clear All
                </Button>
              </motion.div>
            </motion.div>
          )}
        </motion.div>

        {/* Ads Grid */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-12">
          {ads.map((ad, index) => (
            <motion.div
              key={ad.id}
              initial={{ opacity: 0, y: 30 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true }}
              transition={{ delay: index * 0.05 }}
            >
              <AdCard {...ad} />
            </motion.div>
          ))}
        </div>

        {/* Scroll for More */}
        <motion.div 
          initial={{ opacity: 0 }}
          whileInView={{ opacity: 1 }}
          viewport={{ once: true }}
          className="text-center"
        >
          <p className={`${getTextColor("40")} text-lg tracking-wide`}>
            Scroll for more amazing finds
          </p>
          <motion.div
            animate={{ y: [0, 10, 0] }}
            transition={{ duration: 2, repeat: Infinity }}
            className={`w-1 h-16 bg-gradient-to-b ${colors.gradientFull} mx-auto mt-4 rounded-full`}
          />
        </motion.div>
      </div>
    </section>
  );
}