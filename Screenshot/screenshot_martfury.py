"""
Optimized Martfury Demo Site Screenshot Script using Playwright
Visits all pages of https://martfury.botble.com/ and saves screenshots
Features: Async crawling, progress tracking, ETA, parallel processing
"""

import asyncio
import os
import time
from collections import deque
from datetime import datetime
from typing import List, Set
from urllib.parse import urljoin, urlparse

from playwright.async_api import Browser, Page, async_playwright


class MartfuryScreenshotter:
    def __init__(self, base_url: str, output_folder: str = "martfury_screenshots"):
        self.base_url = base_url
        self.output_folder = output_folder
        self.visited_urls: Set[str] = set()
        self.url_queue: deque = deque()
        self.domain = urlparse(base_url).netloc
        self.visited_urls_file = os.path.join(output_folder, "visited_urls.txt")
        self.failed_urls: List[str] = []

        # Configuration
        self.max_pages = 300
        self.concurrent_pages = 3  # Number of concurrent page loads
        self.timeout = 20000  # 20 seconds per page
        self.screenshot_delay = 1  # seconds to wait after page load
        self.full_page_screenshot = (
            False  # Set True for full page, False for viewport only
        )

        # Stats
        self.start_time = None
        self.pages_captured = 0
        self.pages_failed = 0

        # Create output folder
        os.makedirs(output_folder, exist_ok=True)

        # Load previously visited URLs if exists
        self.load_visited_urls()

    def print_progress(self, message: str):
        """Print timestamped progress message"""
        timestamp = datetime.now().strftime("%H:%M:%S")
        print(f"[{timestamp}] {message}")

    def is_valid_url(self, url: str) -> bool:
        """Check if URL belongs to the same domain"""
        parsed = urlparse(url)
        return parsed.netloc == self.domain

    def sanitize_filename(self, url: str) -> str:
        """Convert URL to safe filename"""
        filename = url.replace("https://", "").replace("http://", "")
        parts = filename.split("/")
        if len(parts) > 1:
            filename = "/".join(parts[1:])
        else:
            filename = "home"

        filename = filename.replace("/", "_")
        filename = filename.replace("?", "__")
        filename = filename.replace("&", "_")
        filename = filename.replace("=", "_")
        filename = filename.strip("_")

        if not filename:
            filename = "home"

        return f"{filename}.png"

    def get_eta(self) -> str:
        """Calculate estimated time remaining"""
        if self.pages_captured == 0 or not self.start_time:
            return "Calculating..."

        elapsed = time.time() - self.start_time
        avg_time_per_page = elapsed / self.pages_captured
        remaining_pages = max(0, self.max_pages - len(self.visited_urls))
        eta_seconds = remaining_pages * avg_time_per_page

        if eta_seconds < 60:
            return f"{int(eta_seconds)}s"
        elif eta_seconds < 3600:
            return f"{int(eta_seconds // 60)}m {int(eta_seconds % 60)}s"
        else:
            hours = int(eta_seconds // 3600)
            minutes = int((eta_seconds % 3600) // 60)
            return f"{hours}h {minutes}m"

    def print_stats(self):
        """Print current statistics"""
        progress = min(100, int((len(self.visited_urls) / self.max_pages) * 100))
        self.print_progress(
            f"Progress: {progress}% | "
            f"Captured: {self.pages_captured} | "
            f"Failed: {self.pages_failed} | "
            f"Queue: {len(self.url_queue)} | "
            f"ETA: {self.get_eta()}"
        )

    async def capture_screenshot(self, page: Page, url: str):
        """Capture screenshot of current page"""
        filename = self.sanitize_filename(url)
        filepath = os.path.join(self.output_folder, filename)

        # Ensure filename is unique
        counter = 1
        original_filepath = filepath
        while os.path.exists(filepath):
            name, ext = os.path.splitext(original_filepath)
            filepath = f"{name}_{counter}{ext}"
            counter += 1

        # Take screenshot
        await page.screenshot(
            path=filepath, full_page=self.full_page_screenshot, timeout=10000
        )

        self.pages_captured += 1
        self.print_progress(f"✓ [{len(self.visited_urls)}/{self.max_pages}] {url}")
        self.print_stats()

        return filepath

    async def get_links(self, page: Page) -> List[str]:
        """Extract all links from current page"""
        links = await page.evaluate("""() => {
            return Array.from(document.querySelectorAll('a[href]'))
                .map(a => a.href)
                .filter(href => href.startsWith('http'));
        }""")
        return links

    def should_skip_url(self, url: str) -> bool:
        """Check if URL should be skipped"""
        skip_patterns = [
            "mailto:",
            "tel:",
            "javascript:",
            "#",
            "logout",
            "print",
            "pdf",
            "admin",
            "/api/",
            "/ajax/",
            "?=",
            "?page=",
            "cart",
            "checkout",
            "wishlist",
            "compare",
            "track-order",
        ]

        # Skip if already visited
        if url in self.visited_urls:
            return True

        # Skip if max pages reached
        if len(self.visited_urls) >= self.max_pages:
            return True

        # Skip if not valid domain
        if not self.is_valid_url(url):
            return True

        # Skip certain patterns
        url_lower = url.lower()
        if any(pattern in url_lower for pattern in skip_patterns):
            return True

        # Skip duplicate query params
        if "=" in url and url.count("=") > 2:
            return True

        return False

    async def process_page(self, page: Page, url: str):
        """Process a single page: navigate, screenshot, extract links"""
        try:
            await page.goto(url, wait_until="networkidle", timeout=self.timeout)
            await asyncio.sleep(self.screenshot_delay)

            # Mark as visited
            self.visited_urls.add(url)

            # Capture screenshot
            await self.capture_screenshot(page, url)

            # Get and queue links
            links = await self.get_links(page)
            for link in links:
                if not self.should_skip_url(link):
                    self.url_queue.append(link)

        except Exception as e:
            self.pages_failed += 1
            self.failed_urls.append(url)
            self.print_progress(f"✗ Error: {url} - {str(e)[:50]}")

    async def worker(self, page: Page):
        """Worker coroutine that processes pages from the queue"""
        while True:
            if len(self.visited_urls) >= self.max_pages:
                break

            if not self.url_queue:
                await asyncio.sleep(0.5)
                continue

            url = self.url_queue.popleft()
            if url in self.visited_urls:
                continue

            await self.process_page(page, url)

    def load_visited_urls(self):
        """Load previously visited URLs from file"""
        if os.path.exists(self.visited_urls_file):
            with open(self.visited_urls_file, "r") as f:
                for line in f:
                    url = line.strip()
                    if url:
                        self.visited_urls.add(url)
            if self.visited_urls:
                self.print_progress(
                    f"Loaded {len(self.visited_urls)} previously visited URLs"
                )

    def save_visited_urls(self):
        """Save visited URLs to file"""
        with open(self.visited_urls_file, "w") as f:
            for url in sorted(self.visited_urls):
                f.write(url + "\n")

    def generate_summary(self):
        """Generate a summary HTML file"""
        summary_file = os.path.join(self.output_folder, "index.html")

        with open(summary_file, "w", encoding="utf-8") as f:
            f.write(f"""<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Martfury Screenshots</title>
    <style>
        body {{
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f5f5f5;
        }}
        h1 {{
            color: #333;
            margin-bottom: 10px;
        }}
        .stats {{
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }}
        .stats-item {{
            display: inline-block;
            margin-right: 30px;
            margin-bottom: 10px;
        }}
        .stats-label {{
            font-weight: bold;
            color: #666;
            margin-right: 5px;
        }}
        .stats-value {{
            color: #333;
            font-size: 1.2em;
        }}
        .screenshot-grid {{
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }}
        .screenshot-item {{
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }}
        .screenshot-item:hover {{
            transform: translateY(-5px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }}
        .screenshot-item img {{
            width: 100%;
            height: auto;
            display: block;
            border-bottom: 1px solid #eee;
        }}
        .screenshot-info {{
            padding: 15px;
        }}
        .screenshot-url {{
            font-size: 13px;
            color: #666;
            word-break: break-all;
            margin-bottom: 10px;
            font-family: monospace;
        }}
        .screenshot-link {{
            display: inline-block;
            background: #007bff;
            color: white;
            text-decoration: none;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 13px;
            margin-right: 5px;
            margin-bottom: 5px;
        }}
        .screenshot-link:hover {{
            background: #0056b3;
        }}
        .screenshot-link.secondary {{
            background: #6c757d;
        }}
        .screenshot-link.secondary:hover {{
            background: #545b62;
        }}
        .failed-urls {{
            background: #fff3cd;
            padding: 20px;
            border-radius: 8px;
            margin-top: 30px;
            border-left: 4px solid #ffc107;
        }}
    </style>
</head>
<body>
    <h1>📸 Martfury Demo Screenshots</h1>
    <div class="stats">
        <div class="stats-item">
            <span class="stats-label">Total Pages:</span>
            <span class="stats-value">{len(self.visited_urls)}</span>
        </div>
        <div class="stats-item">
            <span class="stats-label">Captured:</span>
            <span class="stats-value">{self.pages_captured}</span>
        </div>
        <div class="stats-item">
            <span class="stats-label">Failed:</span>
            <span class="stats-value">{self.pages_failed}</span>
        </div>
        <div class="stats-item">
            <span class="stats-label">Duration:</span>
            <span class="stats-value">{int(time.time() - self.start_time)}s</span>
        </div>
        <div class="stats-item">
            <span class="stats-label">Date:</span>
            <span class="stats-value">{datetime.now().strftime("%Y-%m-%d %H:%M:%S")}</span>
        </div>
    </div>
    <div class="screenshot-grid">
""")

            for url in sorted(self.visited_urls):
                filename = self.sanitize_filename(url)
                f.write(f"""
        <div class="screenshot-item">
            <a href="{filename}" target="_blank">
                <img src="{filename}" alt="{url}" loading="lazy">
            </a>
            <div class="screenshot-info">
                <div class="screenshot-url">{url}</div>
                <a href="{filename}" class="screenshot-link" target="_blank">View Full Size</a>
                <a href="{url}" class="screenshot-link secondary" target="_blank">Visit Page</a>
            </div>
        </div>
""")

            f.write("""
    </div>
""")

            if self.failed_urls:
                f.write("""
    <div class="failed-urls">
        <h3>⚠️ Failed URLs</h3>
        <ul>
""")
                for url in self.failed_urls:
                    f.write(f'            <li><a href="{url}">{url}</a></li>\n')
                f.write("""
        </ul>
    </div>
""")

            f.write("""
</body>
</html>
""")

        self.print_progress(f"✓ Generated summary: {summary_file}")

    async def run(self, max_pages: int = 300):
        """Main execution method"""
        self.max_pages = max_pages
        self.start_time = time.time()

        self.print_progress("=" * 60)
        self.print_progress("Starting Martfury screenshot capture...")
        self.print_progress(f"Base URL: {self.base_url}")
        self.print_progress(f"Output Folder: {self.output_folder}")
        self.print_progress(f"Max Pages: {max_pages}")
        self.print_progress(f"Concurrent Pages: {self.concurrent_pages}")
        self.print_progress(f"Full Page Screenshot: {self.full_page_screenshot}")
        self.print_progress("=" * 60)

        async with async_playwright() as p:
            browser = await p.chromium.launch(
                headless=True,
                args=["--no-sandbox", "--disable-setuid-sandbox"],
            )

            # Create context with viewport
            context = await browser.new_context(
                viewport={"width": 1920, "height": 1080},
                user_agent="Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
            )

            # Create multiple pages for concurrent processing
            pages = []
            for i in range(self.concurrent_pages):
                page = await context.new_page()
                pages.append(page)

            try:
                # Start with base URL
                self.url_queue.append(self.base_url)

                # Create worker tasks
                workers = []
                for page in pages:
                    worker = asyncio.create_task(self.worker(page))
                    workers.append(worker)

                # Wait for workers to complete
                await asyncio.gather(*workers)

                # Save progress
                self.save_visited_urls()

                # Generate summary
                self.generate_summary()

                duration = time.time() - self.start_time

                self.print_progress("=" * 60)
                self.print_progress("✅ Completed successfully!")
                self.print_progress(f"Total pages captured: {self.pages_captured}")
                self.print_progress(f"Pages failed: {self.pages_failed}")
                self.print_progress(
                    f"Duration: {duration:.2f} seconds ({duration / 60:.2f} minutes)"
                )
                self.print_progress(
                    f"Avg time per page: {duration / max(self.pages_captured, 1):.2f}s"
                )
                self.print_progress(
                    f"Screenshots saved in: {os.path.abspath(self.output_folder)}"
                )
                self.print_progress(
                    f"View summary: {os.path.join(self.output_folder, 'index.html')}"
                )
                self.print_progress("=" * 60)

            except KeyboardInterrupt:
                self.print_progress("\n⚠️ Interrupted by user")
                self.save_visited_urls()
            except Exception as e:
                self.print_progress(f"\n❌ Error occurred: {str(e)}")
                raise
            finally:
                await browser.close()


# Main execution
async def main():
    # Configuration - EDIT THESE SETTINGS
    BASE_URL = "https://martfury.botble.com/"
    OUTPUT_FOLDER = "martfury_screenshots"
    MAX_PAGES = 100  # Start with 100 pages for testing

    # Create and run screenshotter
    screenshotter = MartfuryScreenshotter(
        base_url=BASE_URL, output_folder=OUTPUT_FOLDER
    )

    await screenshotter.run(max_pages=MAX_PAGES)


if __name__ == "__main__":
    asyncio.run(main())
