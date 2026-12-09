"""Print authorized project data with the original Selection Suite pages, offline."""
import json
import shutil
from urllib.parse import unquote, urlsplit

from playwright.sync_api import sync_playwright


def render(saved, suite, language):
    project = saved["project"]
    draft = saved.get("quoteDraft") or {}
    items = project["items"]
    if not items:
        raise ValueError("The project has no printable items.")
    meta = project.get("meta") or {}
    identity = {**meta, **{k: project[k] for k in ("id", "name", "reference", "contact") if project.get(k)}}
    common = dict(project=identity, items=items, outputLanguage=language)
    technical = dict(common, createdAt=project["updatedAt"])
    totals = draft.get("totals") or {}
    currencies = {item["priceCurrency"] for item in items if item.get("priceCurrency")}
    if len(currencies) > 1:
        raise ValueError("The Suite quotation requires a single currency.")
    currency = totals.get("currency") or next(iter(currencies), "EUR")
    if currencies and currency not in currencies:
        raise ValueError("The project and quotation currencies differ.")
    quotation = dict(common, version=3, format="auto", currency=currency,
                     createdAt=draft.get("createdAt") or project["updatedAt"],
                     quotationNumber=meta.get("lastQuotationNumber", ""),
                     globalDiscount=meta.get("globalDiscount", 0))
    state = {"vensis_access_mode_v1": "guest", "vensis_language_v1": language,
             "vensis_guest_project_print_snapshot_v1": json.dumps(technical),
             "vensis_guest_active_quotation_v1": json.dumps(quotation)}
    origin = "https://suite.invalid"
    def assets(route):
        url = urlsplit(route.request.url)
        path = (suite / unquote(url.path).lstrip("/")).resolve()
        if (url.scheme == "https" and url.netloc == "suite.invalid" and route.request.method == "GET"
                and path.is_relative_to(suite) and path.is_file()
                and path.suffix.lower() in {".html", ".js", ".css", ".png", ".jpg", ".jpeg", ".webp", ".svg", ".woff", ".woff2", ".json", ".gif", ".ico"}):
            route.fulfill(path=path)
        else:
            route.abort()
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=shutil.which("chromium") or None)
        context = browser.new_context(timezone_id="Europe/Istanbul", locale="tr-TR" if language == "tr" else "en-GB",
                                      service_workers="block")
        context.route("**/*", assets)
        context.add_init_script("if (location.origin === 'https://suite.invalid') {" +
                                "for(const [k,v] of Object.entries(" + json.dumps(state) + ")) localStorage.setItem(k,v);}")
        documents = {}
        for template, selector, name in [("project-print", "#projectPrintRoot .project-overview", "Proje"),
                                         ("quotation", "#quotationContent", "Teklif")]:
            page = context.new_page()
            page.goto(f"{origin}/{template}.html?lang={language}", wait_until="networkidle")
            page.locator(selector).wait_for(state="visible")
            if identity["name"] not in page.locator(selector).inner_text():
                raise ValueError("The Suite preview does not contain the requested project.")
            if name == "Proje" and page.locator("#projectPrintRoot .datasheet-page").count() != len(items):
                raise ValueError("The Suite did not render every technical sheet.")
            if name == "Teklif" and totals.get("netTotal") is not None:
                matches = page.evaluate("""({amount, lang}) => {
                    const expected = Number(amount).toLocaleString(lang, {minimumFractionDigits:2,maximumFractionDigits:2});
                    const shown = document.querySelector('#quoteTotal').textContent;
                    return shown.replace(/[^0-9.,-]/g,'') === expected || (Number(amount) === 0 && shown === '-');
                }""", {"amount": totals["netTotal"], "lang": "tr-TR" if language == "tr" else "en-GB"})
                if not matches:
                    raise ValueError("The saved quotation total differs from the current Suite preview.")
            page.evaluate("async () => {await document.fonts.ready; await Promise.all(Array.from(document.images,i=>i.decode().catch(()=>{})))}")
            documents[name] = page.pdf(format="A4", prefer_css_page_size=True, print_background=True)
            page.close()
        browser.close()
    return documents
