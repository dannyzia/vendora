import { useState, useRef } from "react";
import { Navbar } from "./components/Navbar";
import { HeroSection } from "./components/HeroSection";
import { BlogSection } from "./components/BlogSection";
import { AdsSection } from "./components/AdsSection";
import { ThemeProvider } from "./context/ThemeContext";

export default function App() {
  const [isLoggedIn] = useState(false);
  const adsSectionRef = useRef<HTMLDivElement>(null);
  const blogSectionRef = useRef<HTMLDivElement>(null);

  const scrollToAds = () => {
    const adsSection = document.getElementById("ads-section");
    if (adsSection) {
      adsSection.scrollIntoView({ behavior: "smooth" });
    }
  };

  const scrollToBlogs = () => {
    const blogsSection = document.getElementById("blogs-section");
    if (blogsSection) {
      blogsSection.scrollIntoView({ behavior: "smooth" });
    }
  };

  return (
    <ThemeProvider>
      <AppContent 
        isLoggedIn={isLoggedIn} 
        scrollToAds={scrollToAds} 
        scrollToBlogs={scrollToBlogs}
        adsSectionRef={adsSectionRef}
        blogSectionRef={blogSectionRef}
      />
    </ThemeProvider>
  );
}

function AppContent({ isLoggedIn, scrollToAds, scrollToBlogs, adsSectionRef, blogSectionRef }: any) {
  return (
    <div className="min-h-screen bg-[var(--bg-primary)] transition-colors duration-300">
      <Navbar isLoggedIn={isLoggedIn} onShowAds={scrollToAds} onShowBlogs={scrollToBlogs} />
      <div className="pt-20">
        <HeroSection />
        <div ref={blogSectionRef} id="blogs-section">
          <BlogSection />
        </div>
        <div ref={adsSectionRef}>
          <AdsSection />
        </div>
      </div>
    </div>
  );
}