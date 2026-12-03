<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="پودینه؛ سامانه‌ی آموزشی مدرسه برای دانش‌آموزان، معلمان و والدین با کلاس‌ها، تکلیف، آزمون و ارتباط یکپارچه.">
    <meta name="theme-color" content="#f5f1ff">

    <title>پودینه | مدرسه، یک قدم هوشمندتر</title>

    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/landing.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/liquid-glass.css">

    <script src="assets/js/main.js" defer></script>
    <script src="assets/js/landing.js" defer></script>
</head>

<body>

    <!-- پس‌زمینه متحرک -->
    <div class="background-effects">
        <span class="bubble bubble-one"></span>
        <span class="bubble bubble-two"></span>
        <span class="bubble bubble-three"></span>
        <span class="bubble bubble-four"></span>
    </div>

    
<a class="skip-link" href="#main-content">رفتن به محتوای اصلی</a>

<!-- هدر اصلی پودینه -->
<header class="main-header">

<!-- لوگو -->
<a href="index.php" class="brand" aria-label="صفحه اصلی پودینه">
    <img
        class="brand-logo"
        src="assets/images/logo/logo.svg"
        alt="پودینه - مدرسه هوشمند"
    >
</a>

<!-- منوی اصلی -->
<nav class="main-nav" aria-label="ناوبری اصلی">
    <a href="#home" class="active">خانه</a>
    <a href="#about">درباره پودینه</a>
    <a href="#features">امکانات</a>
    <a href="#preview">پیش‌نمایش</a>
    <a href="#contact">ارتباط با ما</a>
</nav>

<!-- تغییر تم -->
<button
    type="button"
    class="theme-toggle"
    id="themeToggle"
    aria-label="تغییر حالت نمایش"
    title="تغییر حالت نمایش"
>
    ☾
</button>

</header>



    <!-- بخش معرفی -->
    <main id="main-content" tabindex="-1">

        <section class="hero-section" id="home">

            <div class="hero-content">

                <div class="hero-text">

                    <span class="hero-badge">
                        ✨ نسل جدید آموزش هوشمند
                    </span>

                    <h1>
                        مدرسه،
                        <br>
                        یک قدم هوشمندتر.
                    </h1>

                    <h2 class="hero-brand">
                        پودینه
                    </h2>

                    <p>
                        پلتفرم آموزشی مدرن برای دانش‌آموزان،
                        معلمان و والدین؛ با امکانات کامل و
                        تجربه‌ای متفاوت از یادگیری.
                    </p>

                    <div class="hero-buttons">

                        <a href="#features" class="button button-secondary">
                            مشاهده امکانات
                        </a>

                        <a href="login.php" class="button button-primary">
                            ورود به سامانه
                            <span>←</span>
                        </a>

                    </div>

                </div>


                <!-- تصویرسازی مدرسه -->
                <div class="hero-illustration">

                    <div class="hero-glow"></div>

                    <img
                        src="assets/images/hero/school-hero.png"
                        alt="دانش‌آموزان در فضای مدرسه پودینه"
                        class="hero-image"
                    >

                    <div class="floating-element floating-book">
                        📚
                    </div>

                    <div class="floating-element floating-star">
                        ✦
                    </div>

                </div>

            

                <!-- ورود کاربران -->
                <section class="login-section hero-login" id="login">
                
                <div class="login-card">
                
                    <!-- عنوان کارت -->
                    <div class="login-card-header">
                        <h2>ورود به پودینه</h2>
                        <p>برای ورود، نقش خود را انتخاب کنید</p>
                    </div>
                
                    <!-- انتخاب نقش -->
                    <div class="role-selection">
                
                        <a href="login.php?role=student"
                           class="role-card active"
                           data-role="student">
                            <span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M2 8.5 12 3l10 5.5L12 14 2 8.5Zm4 3.2v4.1c3.6 2.5 8.4 2.5 12 0v-4.1l-6 3.3-6-3.3Zm14-2.1v5.1h1.5V8.8L20 9.6Z"/></svg></span>
                            <span>دانش‌آموز</span>
                        </a>
                
                        <a href="login.php?role=teacher"
                           class="role-card"
                           data-role="teacher">
                            <span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 12a4.2 4.2 0 1 0 0-8.4 4.2 4.2 0 0 0 0 8.4ZM4 21v-2.2a8 8 0 0 1 16 0V21H4Z"/></svg></span>
                            <span>معلم</span>
                        </a>
                
                        <a href="login.php?role=parent"
                           class="role-card"
                           data-role="parent">
                            <span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8.2 11.2a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm7.6 0a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM1.5 20v-1.6a6.7 6.7 0 0 1 13.4 0V20H1.5Zm13.2-6.1a5.8 5.8 0 0 1 7.8 5.4V20h-6v-1.6a8.3 8.3 0 0 0-1.8-4.5Z"/></svg></span>
                            <span>والدین</span>
                        </a>
                
                        <a href="login.php?role=admin"
                           class="role-card"
                           data-role="admin">
                            <span class="role-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 2 20 5v6.2c0 5.2-3.4 8.7-8 10.8-4.6-2.1-8-5.6-8-10.8V5l8-3Zm0 3.1L6.5 7v4.2c0 3.6 2.1 6.1 5.5 7.8 3.4-1.7 5.5-4.2 5.5-7.8V7L12 5.1Z"/></svg></span>
                            <span>مدیر مدرسه</span>
                        </a>
                
                
                    </div>
                
                    <!-- فرم ورود -->
                    <form action="login.php"
                          method="POST"
                          class="login-form">
                
                        <input
                            type="hidden"
                            name="role"
                            id="selectedRole"
                            value="student"
                        >
                
                        <!-- نام کاربری -->
                        <div class="form-group">
                
                            <label for="username">
                                نام کاربری
                            </label>
                
                            <input
                                type="text"
                                id="username"
                                name="username"
                                placeholder="نام کاربری خود را وارد کنید"
                                autocomplete="username"
                                required
                            >
                
                        </div>
                
                        <!-- رمز عبور -->
                        <div class="form-group">
                
                            <label for="password">
                                رمز عبور
                            </label>
                
                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="رمز عبور خود را وارد کنید"
                                autocomplete="current-password"
                                required
                            >
                
                        </div>
                
                        <!-- دکمه ورود -->
                        <button
                            type="submit"
                            class="button button-primary login-submit"
                        >
                            <span>ورود به پودینه</span>
                            <span aria-hidden="true">←</span>
                        </button>
                
                    </form>
                
                    <!-- پایین کارت -->
                    <div class="login-footer">
                        <span>رمز عبور را فراموش کرده‌اید؟ با مدیر مدرسه تماس بگیرید.</span>
                    </div>
                
                </div>
                
                </section>

        
                



            </div>

        </section>

        <section class="dashboard-preview" id="preview">
                
                
                            <div class="dashboard-showcase">
                
                                <div class="student-dashboard-preview">
                
                                    <div class="preview-sidebar">
                                        <div class="preview-logo">🎓 پودینه</div>
                                        <div class="preview-menu active">⌂ داشبورد</div>
                                        <div class="preview-menu">آزمون‌ها</div>
                                        <div class="preview-menu">کلاس‌ها</div>
                                        <div class="preview-menu">پیام‌ها</div>
                                        <div class="preview-menu">گزارش پیشرفت</div>
                                    </div>
                
                
                                    <div class="preview-content">
                
                                        <div class="preview-topbar">
                                            <h3>داشبورد دانش‌آموز</h3>
                                            <span>🔔</span>
                                        </div>
                
                
                                        <div class="preview-stats">
                
                                            <div class="stat-card purple">
                                                <span>امتیاز کل</span>
                                                <strong>۸۵۰</strong>
                                            </div>
                
                                            <div class="stat-card mint">
                                                <span>میانگین نمرات</span>
                                                <strong>۱۹.۲</strong>
                                            </div>
                
                                            <div class="stat-card peach">
                                                <span>آزمون‌های انجام‌شده</span>
                                                <strong>۱۲</strong>
                                            </div>
                
                                        </div>
                
                
                                        <div class="preview-bottom">
                
                                            <div class="progress-card">
                                                <h3>پیشرفت تحصیلی</h3>
                                                <div class="progress-circle">
                                                    <span>۷۸٪</span>
                                                </div>
                                            </div>
                
                                            <div class="next-exam-card">
                                                <h3>آزمون بعدی</h3>
                                                <p>ریاضی - فصل سوم</p>
                                                <span>چهارشنبه ساعت ۱۰:۰۰</span>
                                            </div>
                
                                        </div>
                
                                    </div>
                
                                </div>
                
                
                                <div class="admin-dashboard-preview">
                
                                    <div class="admin-preview-sidebar">
                
                                        <div class="admin-preview-logo">
                                            🎓 پودینه
                                        </div>
                
                                        <div class="admin-preview-user">
                                            مدیر مدرسه
                                        </div>
                
                                        <div class="admin-preview-menu active">
                                            داشبورد مدیریتی
                                        </div>
                
                                        <div class="admin-preview-menu">
                                            مدیریت دانش‌آموزان
                                        </div>
                
                                        <div class="admin-preview-menu">
                                            مدیریت معلمان
                                        </div>
                
                                        <div class="admin-preview-menu">
                                            کلاس‌ها
                                        </div>
                
                                        <div class="admin-preview-menu">
                                            آزمون‌ها
                                        </div>
                
                                    </div>
                
                
                                    <div class="admin-preview-content">
                
                                        <h3>داشبورد مدیریتی</h3>
                
                                        <div class="admin-stats">
                
                                            <div class="admin-stat green">
                                                <span>دانش‌آموزان</span>
                                                <strong>۲۴۵</strong>
                                            </div>
                
                                            <div class="admin-stat purple">
                                                <span>معلمان</span>
                                                <strong>۱۸</strong>
                                            </div>
                
                                            <div class="admin-stat blue">
                                                <span>کلاس‌ها</span>
                                                <strong>۹</strong>
                                            </div>
                
                                            <div class="admin-stat orange">
                                                <span>آزمون‌ها</span>
                                                <strong>۳۲</strong>
                                            </div>
                
                                        </div>
                
                
                                        <div class="admin-chart-placeholder">
                                            <span>📈</span>
                                            <p>آمار فعالیت‌های مدرسه</p>
                                        </div>
                
                                    </div>
                
                                </div>
                
                            </div>
                
                        </section>




       
<!-- امکانات -->
        <section class="features-section" id="features">

            <div class="section-heading">

                <span>امکانات پودینه</span>

                <h2>
                    همه چیز برای یک مدرسه هوشمند
                </h2>

                <p>
                    آموزش، ارتباط، مدیریت و پیشرفت؛
                    همه در یک سامانه
                </p>

            </div>


            <div class="features-grid">

                <article class="feature-card">
                    <span class="feature-icon">📚</span>
                    <h3>آموزش هوشمند</h3>
                    <p>آزمون، تکلیف، تمرین و کتابخانه آموزشی</p>
                </article>

                <article class="feature-card">
                    <span class="feature-icon">💬</span>
                    <h3>ارتباط یکپارچه</h3>
                    <p>گفت‌وگوی خصوصی، گروهی و کلاس آنلاین</p>
                </article>

                <article class="feature-card">
                    <span class="feature-icon">📊</span>
                    <h3>رصد پیشرفت</h3>
                    <p>گزارش تحصیلی و پیگیری وضعیت دانش‌آموز</p>
                </article>

                <article class="feature-card">
                    <span class="feature-icon">🤖</span>
                    <h3>دستیار هوشمند</h3>
                    <p>کمک آموزشی برای دانش‌آموز، معلم و والدین</p>
                </article>

            </div>

        </section>


        <!-- درباره پودینه -->
        
<section class="about-section" id="about">

<div class="about-content">

    <span class="about-label">درباره پودینه</span>

    <h2>پودینه؛ مدرسه‌ای هوشمندتر</h2>

    <p>
        پودینه با هدف ساده‌تر کردن آموزش،
        تقویت ارتباط میان مدرسه و خانواده
        و فراهم کردن تجربه‌ای بهتر برای
        دانش‌آموزان طراحی می‌شود.
    </p>

    <div class="about-highlight">
        ✨ مدرسه، یک قدم هوشمندتر
    </div>

</div>

<div class="about-decoration">
    <div class="about-decoration-circle">
        🎓
    </div>
</div>

</section>


    </main>


    <!-- فوتر -->
   
<footer class="main-footer" id="contact">

<div class="footer-content">

    <div class="footer-brand">
        <a href="index.php">
            <img
                src="assets/images/logo/logo.svg"
                alt="پودینه"
                class="footer-logo"
            >
        </a>

        <p>
            مدرسه، یک قدم هوشمندتر.
        </p>
    </div>

    <div class="footer-links">
        <a href="#home">صفحه اصلی</a>
        <a href="#features">امکانات</a>
        <a href="#preview">پیش‌نمایش</a>
        <a href="#about">درباره پودینه</a>
    </div>

</div>

<div class="footer-bottom">
    <span class="copyright">
        © تمامی حقوق متعلق به پودینه است.
    </span>

    <span class="footer-made">
        ساخته‌شده با عشق برای مدرسه‌های بهتر
    </span>
</div>

</footer>


</body>
</html>