"""
Diagnostic script to inspect Martfury admin login page
Helps identify correct selectors for login form
"""

import asyncio

from playwright.async_api import async_playwright


async def inspect_login_page():
    """Inspect the login page to find correct selectors"""
    print("=" * 60)
    print("Inspecting Martfury Admin Login Page")
    print("=" * 60)

    async with async_playwright() as p:
        browser = await p.chromium.launch(headless=False)
        page = await browser.new_page(viewport={"width": 1920, "height": 1080})

        try:
            # Navigate to login page
            print("\nNavigating to login page...")
            await page.goto(
                "https://martfury.botble.com/admin/login",
                wait_until="networkidle",
            )

            # Wait a bit for dynamic content
            await asyncio.sleep(3)

            # Get page title
            title = await page.title()
            print(f"\nPage Title: {title}")

            # Get page URL
            url = page.url
            print(f"Current URL: {url}")

            # Find all input fields
            print("\n" + "=" * 60)
            print("INPUT FIELDS FOUND:")
            print("=" * 60)

            inputs = await page.query_selector_all("input")
            for i, input_elem in enumerate(inputs, 1):
                input_type = await input_elem.get_attribute("type")
                input_name = await input_elem.get_attribute("name")
                input_id = await input_elem.get_attribute("id")
                input_placeholder = await input_elem.get_attribute("placeholder")
                input_class = await input_elem.get_attribute("class")

                print(f"\nInput #{i}:")
                print(f"  Type: {input_type}")
                print(f"  Name: {input_name}")
                print(f"  ID: {input_id}")
                print(f"  Placeholder: {input_placeholder}")
                print(f"  Class: {input_class}")

                # Get nearby label
                if input_id:
                    label = await page.query_selector(f"label[for='{input_id}']")
                    if label:
                        label_text = await label.inner_text()
                        print(f"  Label: {label_text}")

            # Find all buttons
            print("\n" + "=" * 60)
            print("BUTTONS/SUBMIT ELEMENTS FOUND:")
            print("=" * 60)

            buttons = await page.query_selector_all("button, input[type='submit']")
            for i, btn in enumerate(buttons, 1):
                tag_name = await btn.evaluate("el => el.tagName")
                btn_type = await btn.get_attribute("type")
                btn_text = await btn.inner_text()
                btn_name = await btn.get_attribute("name")
                btn_class = await btn.get_attribute("class")

                print(f"\nButton #{i}:")
                print(f"  Tag: {tag_name}")
                print(f"  Type: {btn_type}")
                print(f"  Text: {btn_text.strip() if btn_text else 'N/A'}")
                print(f"  Name: {btn_name}")
                print(f"  Class: {btn_class}")

            # Check form action
            print("\n" + "=" * 60)
            print("FORM DETAILS:")
            print("=" * 60)

            forms = await page.query_selector_all("form")
            for i, form in enumerate(forms, 1):
                form_action = await form.get_attribute("action")
                form_method = await form.get_attribute("method")
                print(f"\nForm #{i}:")
                print(f"  Action: {form_action}")
                print(f"  Method: {form_method}")

            # Check for any error messages
            print("\n" + "=" * 60)
            print("CHECKING FOR ERROR MESSAGES:")
            print("=" * 60)

            # Look for common error message selectors
            error_selectors = [
                ".alert",
                ".error",
                ".alert-danger",
                ".alert-error",
                "[role='alert']",
                ".message",
                ".notification",
            ]

            for selector in error_selectors:
                elements = await page.query_selector_all(selector)
                if elements:
                    print(f"\nFound elements with selector: {selector}")
                    for elem in elements:
                        text = await elem.inner_text()
                        if text.strip():
                            print(f"  - {text.strip()}")

            # Take a screenshot for visual reference
            print("\n" + "=" * 60)
            print("TAKING SCREENSHOT FOR REFERENCE...")
            print("=" * 60)

            await page.screenshot(path="login_page_inspection.png", full_page=True)
            print("Screenshot saved: login_page_inspection.png")

            # Keep browser open for manual inspection
            print("\n" + "=" * 60)
            print("Browser will stay open for 30 seconds for manual inspection")
            print("Press Ctrl+C to close early")
            print("=" * 60)

            try:
                await asyncio.sleep(30)
            except KeyboardInterrupt:
                print("\nClosed by user")

        except Exception as e:
            print(f"\nError: {str(e)}")

        finally:
            await browser.close()


if __name__ == "__main__":
    asyncio.run(inspect_login_page())
