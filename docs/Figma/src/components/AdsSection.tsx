import { useState } from "react";
import { AdCard } from "./AdCard";
import { Search, SlidersHorizontal } from "lucide-react";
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
    <section id="ads-section" className={`py-20 px-4 bg-gradient-to-b ${colors.bg} to-transparent`}>
      <div className="max-w-7xl mx-auto">
        <h2 className={`${getTextColor()} text-3xl md:text-4xl mb-8`}>Browse Ads</h2>

        {/* Search and Filters */}
        <div className="mb-8 space-y-4">
          {/* Search Bar */}
          <div className="relative">
            <Search className={`absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 ${getTextColor("40")}`} />
            <Input
              type="text"
              placeholder="Search ads..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className={`pl-12 ${getBgColor("5")} ${getBorderColor()} ${getTextColor()} placeholder:${getTextColor("40")} h-12`}
            />
            <Button
              variant="outline"
              size="sm"
              onClick={() => setShowFilters(!showFilters)}
              className={`absolute right-2 top-1/2 -translate-y-1/2 ${getBorderColor()} hover:${getBgColor("10")}`}
            >
              <SlidersHorizontal className="w-4 h-4 mr-2" />
              Filters
            </Button>
          </div>

          {/* Filters */}
          {showFilters && (
            <div className={`grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 p-4 ${getBgColor("5")} rounded-xl border ${getBorderColor()}`}>
              <Select value={category} onValueChange={setCategory}>
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()}`}>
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
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()}`}>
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
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()}`}>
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
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()}`}>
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
                <SelectTrigger className={`${getBgColor("5")} ${getBorderColor()} ${getTextColor()}`}>
                  <SelectValue placeholder="Sort By" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="date">Sort by Date</SelectItem>
                  <SelectItem value="price-low">Price: Low to High</SelectItem>
                  <SelectItem value="price-high">Price: High to Low</SelectItem>
                </SelectContent>
              </Select>

              <Button
                variant="outline"
                onClick={() => {
                  setCategory("all");
                  setCountry("all");
                  setState("all");
                  setCity("all");
                  setSortBy("date");
                }}
                className={`${getBorderColor()} hover:${getBgColor("10")}`}
              >
                Clear Filters
              </Button>
            </div>
          )}
        </div>

        {/* Ads Grid */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
          {ads.map((ad) => (
            <AdCard key={ad.id} {...ad} />
          ))}
        </div>

        {/* Scroll for More */}
        <div className="text-center">
          <p className={getTextColor("40")}>Scroll for more</p>
        </div>
      </div>
    </section>
  );
}