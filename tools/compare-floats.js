// Prints documents to PDF with Chromium; see compare-floats.php. node compare-floats.js DIRECTORY
const {chromium} = require('playwright');
const fs = require('fs');

const path = process.env.PAPYRUS_CHROMIUM;
const start = () => chromium.launch(path ? {executablePath: path} : {});
const print = async (browser, file) => {
    const page = await browser.newPage();
    await page.goto(`file://${file}`);
    await page.evaluate(() => document.fonts.ready);
    await page.pdf({path: `${file}.pdf`, preferCSSPageSize: true, printBackground: true});
    await page.close();
};

(async () => {
    const directory = process.argv[2];
    let browser = await start();
    for (const name of fs.readdirSync(directory).filter((name) => name.endsWith('.html'))) {
        // It cannot print every document, and may hang then.
        let timer;
        const late = new Promise((_, reject) => timer = setTimeout(() => reject(new Error('late')), 10000));
        try {
            await Promise.race([print(browser, `${directory}/${name}`), late]);
        } catch {
            browser.close().catch(() => {});
            browser = await start();
        }
        clearTimeout(timer);
    }
    await browser.close();
    process.exit(0);
})();
