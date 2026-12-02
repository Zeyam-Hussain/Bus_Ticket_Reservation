import fs from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";
import {
  Builder,
  By,
  until,
} from "selenium-webdriver";
import chrome from "selenium-webdriver/chrome.js";

const currentDirectory = path.dirname(fileURLToPath(import.meta.url));
const screenshotDirectory = path.join(currentDirectory, "screenshots");
const logFile = path.join(currentDirectory, "selenium-test-results.log");
const baseUrl = process.env.BASE_URL ?? "http://localhost:8080";
const headless = process.env.HEADLESS === "1";
// Keep visible runs slow enough to follow; override with VISUAL_DELAY_MS=0 if needed.
const visualDelayMs = Number(process.env.VISUAL_DELAY_MS ?? 5000);
const results = [];

await fs.mkdir(screenshotDirectory, { recursive: true });
await fs.writeFile(
  logFile,
  `Selenium WebDriver JavaScript test run\nBase URL: ${baseUrl}\nMode: ${headless ? "headless" : "visible Chrome"}\nStarted: ${new Date().toISOString()}\n\n`,
);

async function findChromeBinary() {
  const candidates = [
    process.env.CHROME_BIN,
    "/usr/bin/google-chrome",
    "/usr/bin/chromium",
    "/snap/bin/chromium",
  ].filter(Boolean);

  for (const candidate of candidates) {
    try {
      await fs.access(candidate);
      return candidate;
    } catch {
      continue;
    }
  }
  return null;
}

const options = new chrome.Options().addArguments(
  "--window-size=1440,1000",
  "--disable-dev-shm-usage",
  "--no-sandbox",
);
const chromeBinary = await findChromeBinary();
if (chromeBinary) {
  options.setChromeBinaryPath(chromeBinary);
}
if (headless) {
  options.addArguments("--headless=new");
}

const chromeService = process.env.CHROMEDRIVER
  ? new chrome.ServiceBuilder(process.env.CHROMEDRIVER)
  : null;

const driverBuilder = new Builder()
  .forBrowser("chrome")
  .setChromeOptions(options);
if (chromeService) {
  driverBuilder.setChromeService(chromeService);
}
const driver = await driverBuilder.build();

async function saveScreenshot(name) {
  const image = await driver.takeScreenshot();
  await fs.writeFile(path.join(screenshotDirectory, name), image, "base64");
}

async function pauseForVisualCheck() {
  if (visualDelayMs > 0) {
    await driver.sleep(visualDelayMs);
  }
}

async function runCase(id, title, test) {
  const startedAt = Date.now();
  try {
    const details = await test();
    const elapsedMs = Date.now() - startedAt;
    results.push({ id, title, status: "PASS", elapsedMs, details });
  } catch (error) {
    const elapsedMs = Date.now() - startedAt;
    const screenshotName = `${id}-failure.png`;
    await saveScreenshot(screenshotName).catch(() => {});
    results.push({
      id,
      title,
      status: "FAIL",
      elapsedMs,
      details: error.message,
      screenshot: screenshotName,
    });
  }
}

try {
  await driver.manage().setTimeouts({ implicit: 0, pageLoad: 20000, script: 10000 });

  await runCase("TC-S01", "Positive signup request opens OTP verification", async () => {
    await driver.get(`${baseUrl}/register`);
    await driver.wait(
      until.elementLocated(By.xpath("//h1[normalize-space()='Create Account']")),
      10000,
      "Signup page heading did not appear",
    );
    await pauseForVisualCheck();

    const email = await driver.wait(
      until.elementLocated(By.id("email")),
      5000,
      "Email field did not appear",
    );
    const password = await driver.findElement(By.id("password"));
    const showPassword = await driver.findElement(
      By.css("button[aria-label='Show password']"),
    );
    const emailAddress = `zeyamhussain@gmail.com`;

    await driver.findElement(By.id("full_name")).sendKeys("Zeyam Hussain");
    await email.sendKeys(emailAddress);
    await driver.findElement(By.id("phone")).sendKeys("+923001234567");
    await password.sendKeys("Fast123@");
    await driver.findElement(By.id("confirm_password")).sendKeys("Fast123@");
    await pauseForVisualCheck();
    await showPassword.click();
    await driver.wait(
      until.elementIsVisible(password),
      3000,
      "Password field stopped being visible",
    );

    const passwordType = await password.getAttribute("type");
    if (passwordType !== "text") {
      throw new Error(`Expected password visibility toggle to set type=text, got ${passwordType}`);
    }
    await pauseForVisualCheck();

    await driver.findElement(By.css("button[type='submit']")).click();
    await driver.wait(
      until.urlContains("/verify-otp"),
      40000,
      "Valid signup did not navigate to OTP verification",
    );
    await driver.wait(
      until.elementLocated(By.xpath("//h1[normalize-space()='Verify Your Email']")),
      10000,
      "OTP verification heading did not appear",
    );

    const otpInputs = await driver.findElements(
      By.css("input[autocomplete='one-time-code']"),
    );
    if (otpInputs.length !== 6) {
      throw new Error(`Expected 6 OTP inputs, found ${otpInputs.length}`);
    }

    const verificationPage = await driver.findElement(By.css("body")).getText();
    if (!verificationPage.includes(emailAddress)) {
      throw new Error("OTP verification page did not display the signup email address");
    }

    await pauseForVisualCheck();
    await saveScreenshot("TC-S01-signup-otp.png");
    return `Valid signup request for ${emailAddress} opened the OTP verification screen with 6 inputs.`;
  });

  await runCase("TC-S02", "Negative invalid email validation", async () => {
    await driver.get(`${baseUrl}/register`);
    await driver.wait(until.elementLocated(By.id("email")), 10000);
    await pauseForVisualCheck();
    await driver.findElement(By.id("full_name")).sendKeys("Zeyam Hussain");
    await driver.findElement(By.id("email")).sendKeys("zeyamhussain");
    await driver.findElement(By.id("phone")).sendKeys("+923001234567");
    await driver.findElement(By.id("password")).sendKeys("Fast123@");
    await driver.findElement(By.id("confirm_password")).sendKeys("Fast123@");
    await pauseForVisualCheck();
    await driver.findElement(By.css("button[type='submit']")).click();

    const error = await driver.wait(
      until.elementLocated(
        By.xpath("//*[normalize-space()='Please enter a valid email address.']"),
      ),
      5000,
      "Expected invalid-email validation message did not appear",
    );
    const message = await error.getText();
    await pauseForVisualCheck();
    await saveScreenshot("TC-S02-invalid-email.png");
    return `Validation displayed: "${message}"`;
  });

  await runCase("TC-S03", "Negative password minimum-length validation", async () => {
    await driver.get(`${baseUrl}/register`);
    await driver.wait(until.elementLocated(By.id("email")), 10000);
    await pauseForVisualCheck();
    await driver.findElement(By.id("full_name")).sendKeys("Zeyam Hussain");
    await driver.findElement(By.id("email")).sendKeys("zeyamhussain610@gmail.com");
    await driver.findElement(By.id("phone")).sendKeys("+923001234567");
    await driver.findElement(By.id("password")).sendKeys("Fast123");
    await driver.findElement(By.id("confirm_password")).sendKeys("Fast123");
    await pauseForVisualCheck();
    await driver.findElement(By.css("button[type='submit']")).click();

    const expectedMessage =
      "Password must be at least 8 characters and include uppercase, lowercase, number, and special character.";
    const error = await driver.wait(
      until.elementLocated(By.xpath(`//*[normalize-space()='${expectedMessage}']`)),
      5000,
      "Expected minimum-password validation message did not appear",
    );
    const message = await error.getText();
    await pauseForVisualCheck();
    await saveScreenshot("TC-S03-short-password.png");
    return `Validation displayed: "${message}"`;
  });
} finally {
  await driver.quit();
}

const summary = results
  .map(
    ({ id, title, status, elapsedMs, details, screenshot }) =>
      `${status} ${id} | ${title} | ${elapsedMs} ms | ${details}${screenshot ? ` | Screenshot: ${screenshot}` : ""}`,
  )
  .join("\n");
const passed = results.filter(({ status }) => status === "PASS").length;
const failed = results.length - passed;
const report = `${summary}\n\nResult: ${passed}/${results.length} passed, ${failed} failed.\nFinished: ${new Date().toISOString()}\n`;
await fs.appendFile(logFile, report);
console.log(report);

if (failed > 0) {
  process.exitCode = 1;
}
