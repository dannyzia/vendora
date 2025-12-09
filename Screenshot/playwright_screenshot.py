"""
Website Screenshot Script using Playwright
Visits every page of a website and saves screenshots
"""

from playwright.sync_api import sync_playwright
import os
from urllib.parse import urljoin, urlparse
import time

class WebsiteScreenshotter:
    def __init__(self, base_url, login_url, username, password, output_folder="screenshots"):
        self.base_url = base_url
        self.login_url = login_url
        self.username = username
        self.password = password
        self.output_folder = output_folder
        self.visited_urls = set()
        self.domain = urlparse(base_url).netloc
        
        # Create output folder
        os.makedirs(output_folder, exist_ok=True)
    
    def is_valid_url(self, url):
        """Check if URL belongs to the same domain"""
        parsed = urlparse(url)
        return parsed.netloc == self.domain
    
    def sanitize_filename(self, url):
        """Convert URL to safe filename"""
        filename = url.replace('https://', '').replace('http://', '')
        filename = filename.replace('/', '_').replace('?', '_').replace('&', '_')
        filename = filename[:200]  # Limit length
        return f"{filename}.png"
    
    def login(self, page):
        """Perform login - customize selectors based on your website"""
        print(f"Logging in at {self.login_url}...")
        page.goto(self.login_url)
        
        # Wait for page to load
        page.wait_for_load_state('networkidle')
        
        # TODO: Customize these selectors for your website
        # Example selectors (you'll need to adjust these):
        page.fill('input[name="username"]', self.username)  # or '#username', '[type="email"]'
        page.fill('input[name="password"]', self.password)  # or '#password'
        page.click('button[type="submit"]')  # or 'input[type="submit"]'
        
        # Wait for navigation after login
        page.wait_for_load_state('networkidle')
        print("Login successful!")
    
    def capture_screenshot(self, page, url):
        """Capture screenshot of current page"""
        filename = self.sanitize_filename(url)
        filepath = os.path.join(self.output_folder, filename)
        
        # Take full page screenshot
        page.screenshot(path=filepath, full_page=True)
        print(f"✓ Captured: {url}")
        return filepath
    
    def get_links(self, page):
        """Extract all links from current page"""
        links = page.evaluate("""() => {
            return Array.from(document.querySelectorAll('a[href]'))
                .map(a => a.href)
                .filter(href => href.startsWith('http'));
        }""")
        return links
    
    def crawl(self, page, url, max_pages=100):
        """Recursively crawl and screenshot pages"""
        if url in self.visited_urls or len(self.visited_urls) >= max_pages:
            return
        
        if not self.is_valid_url(url):
            return
        
        try:
            print(f"\nVisiting: {url}")
            page.goto(url, wait_until='networkidle', timeout=30000)
            time.sleep(1)  # Brief pause for dynamic content
            
            # Mark as visited and capture screenshot
            self.visited_urls.add(url)
            self.capture_screenshot(page, url)
            
            # Get all links on this page
            links = self.get_links(page)
            
            # Recursively visit each link
            for link in links:
                self.crawl(page, link, max_pages)
                
        except Exception as e:
            print(f"✗ Error on {url}: {str(e)}")
    
    def run(self, max_pages=100):
        """Main execution method"""
        with sync_playwright() as p:
            # Launch Edge browser
            browser = p.chromium.launch(
                channel="msedge",  # Use Edge
                headless=False  # Set to True for background operation
            )
            
            context = browser.new_context(
                viewport={'width': 1920, 'height': 1080}
            )
            page = context.new_page()
            
            try:
                # Perform login
                self.login(page)
                
                # Start crawling from base URL
                print(f"\nStarting crawl from: {self.base_url}")
                print(f"Max pages: {max_pages}")
                print("-" * 50)
                
                self.crawl(page, self.base_url, max_pages)
                
                print("\n" + "=" * 50)
                print(f"Completed! Total pages captured: {len(self.visited_urls)}")
                print(f"Screenshots saved in: {self.output_folder}")
                
            finally:
                browser.close()


# Usage Example
if __name__ == "__main__":
    # Configure these settings
    BASE_URL = "http://127.0.0.1:8001/"
    LOGIN_URL = "http://127.0.0.1:8001/admin/login"
    USERNAME = "admin@vendorabd.com"
    PASSWORD = "admin123"
    OUTPUT_FOLDER = "website_screenshots"
    MAX_PAGES = 500  # Limit number of pages
    
    # Create and run screenshotter
    screenshotter = WebsiteScreenshotter(
        base_url=BASE_URL,
        login_url=LOGIN_URL,
        username=USERNAME,
        password=PASSWORD,
        output_folder=OUTPUT_FOLDER
    )
    
    screenshotter.run(max_pages=MAX_PAGES)
