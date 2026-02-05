# Martfury Demo Site Screenshot Tool

This Python script captures screenshots of all pages from the Martfury demo website (https://martfury.botble.com/) using Playwright.

## Features

- 📸 **Full Page Screenshots**: Captures complete page content, including scrollable areas
- 🔄 **Automatic Crawling**: Discovers and visits all internal links
- 💾 **Progress Tracking**: Saves visited URLs to resume interrupted sessions
- 📊 **HTML Summary**: Generates an index page to browse all screenshots
- ⚡ **Resume Capability**: Can skip already-captured pages
- 🎯 **Smart Filtering**: Avoids admin, API, and other irrelevant pages

## Requirements

- Python 3.7 or higher
- Playwright Python package

## Installation

1. **Install Python** (if not already installed)
   - Download from [python.org](https://www.python.org/downloads/)

2. **Install Playwright**
   ```bash
   pip install playwright
   ```

3. **Install Playwright Browsers**
   ```bash
   playwright install chromium
   ```

## Usage

### Basic Usage

Navigate to the `Screenshot` directory and run:

```bash
python screenshot_martfury.py
```

The script will:
1. Visit https://martfury.botble.com/
2. Capture the homepage screenshot
3. Discover all internal links
4. Recursively visit each page and capture screenshots
5. Generate an HTML summary file

### Configuration Options

Edit the `screenshot_martfury.py` file to customize:

```python
# At the bottom of the file, modify these settings:

BASE_URL = "https://martfury.botble.com/"  # Target website
OUTPUT_FOLDER = "martfury_screenshots"     # Where to save screenshots
MAX_PAGES = 300                             # Maximum pages to capture
```

### Viewing Screenshots

After the script completes:

1. **Open the HTML Summary**:
   - Navigate to `Screenshot/martfury_screenshots/`
   - Open `index.html` in your browser
   - Browse all screenshots in a grid view

2. **View Individual Files**:
   - Screenshots are saved as PNG files
   - Filenames mirror the URL structure (e.g., `products__page=2.png`)

3. **Check Progress**:
   - `visited_urls.txt` contains all captured page URLs

## Output Structure

```
Screenshot/
└── martfury_screenshots/
    ├── index.html              # Summary page with all screenshots
    ├── visited_urls.txt        # List of captured page URLs
    ├── home.png                # Homepage screenshot
    ├── products.png            # Products page screenshot
    ├── products__page=2.png    # Products page 2
    └── ...                     # More screenshots
```

## Advanced Options

### Run in Headless Mode (Default)

The script runs in headless mode by default (no visible browser). To see the browser:

```python
# In the run() method, change:
browser = p.chromium.launch(
    headless=False,  # Set to False to see the browser
    args=["--no-sandbox", "--disable-setuid-sandbox"],
)
```

### Customize Viewport

Adjust the screenshot dimensions:

```python
# In the run() method, modify:
context = browser.new_context(
    viewport={"width": 1920, "height": 1080},  # Change dimensions here
    user_agent="Mozilla/5.0 ...",
)
```

### Skip Certain URL Patterns

The script automatically skips URLs containing:
- `mailto:`, `tel:`, `javascript:`
- `#` (anchors)
- `logout`, `print`, `pdf`
- `admin`, `/api/`, `/ajax/`

Add more patterns in the `crawl()` method:

```python
skip_patterns = [
    "mailto:",
    "tel:",
    # ... existing patterns ...
    "cart",          # Skip shopping cart
    "checkout",      # Skip checkout pages
]
```

## Troubleshooting

### Issue: Playwright Not Found

**Error**: `ModuleNotFoundError: No module named 'playwright'`

**Solution**:
```bash
pip install playwright
playwright install chromium
```

### Issue: Browser Launch Fails

**Error**: `Executable doesn't exist at ...`

**Solution**: Install Playwright browsers:
```bash
playwright install chromium
```

### Issue: Timeout Errors

**Error**: `TimeoutError: Timeout 30000ms exceeded`

**Solution**: Increase timeout in the script:
```python
page.goto(url, wait_until="networkidle", timeout=60000)  # 60 seconds
```

### Issue: Too Many Screenshots

The script limits pages to avoid excessive captures. Adjust `MAX_PAGES`:
```python
MAX_PAGES = 100  # Reduce if you have limited disk space
```

### Issue: Resume from Previous Run

The script automatically tracks visited URLs in `visited_urls.txt`. To restart fresh:
1. Delete `visited_urls.txt`
2. Delete the `martfury_screenshots` folder
3. Run the script again

## Performance Tips

- **Reduce MAX_PAGES**: Limit the number of pages for faster execution
- **Increase Wait Time**: Adjust `time.sleep()` for slower connections
- **Use Headless Mode**: Default for better performance
- **Filter URLs**: Add more skip patterns to avoid unnecessary pages

## Example Output

```
Starting Martfury screenshot capture...
Base URL: https://martfury.botble.com/
Output Folder: martfury_screenshots
Max Pages: 300
============================================================

[1] Visiting: https://martfury.botble.com/
✓ Captured: https://martfury.botble.com/

[2] Visiting: https://martfury.botble.com/products
✓ Captured: https://martfury.botble.com/products

[3] Visiting: https://martfury.botble.com/products?page=2
✓ Captured: https://martfury.botble.com/products?page=2

... (more pages)

============================================================
✅ Completed successfully!
Total pages captured: 45
Duration: 123.45 seconds
Screenshots saved in: C:\...\Screenshot\martfury_screenshots
Open ...\martfury_screenshots\index.html to view all screenshots
============================================================
```

## Notes

- The script respects the website's robots.txt (implicit through link discovery)
- Screenshots are captured at 1920x1080 resolution by default
- Dynamic content (JavaScript-rendered) is captured after a 2-second delay
- The script may take several minutes to complete depending on the number of pages

## License

This script is provided as-is for educational and development purposes.

## Support

For issues or questions, check the [Playwright documentation](https://playwright.dev/python/).