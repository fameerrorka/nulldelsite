# NULLMARKET v1.0.2

Разделение слоёв: PHP / HTML-шаблоны / CSS / JS.

## Структура
```
pages/home.php           -  только PHP (данные)
templates/home.php       -  HTML главной
templates/header.php     -  HTML шапки
templates/footer.php     -  HTML подвала
includes/header.php      -  логика шапки
includes/footer.php      -  логика подвала
assets/css/theme.css     -  темы
assets/css/header.css    -  шапка
assets/css/footer.css
assets/css/home.css
assets/css/legacy-home.css  -  стили контента главной (оригинал)
assets/js/theme.js
assets/js/header.js
assets/js/home.js
```

## Header
- отдельный компонент
- dark/light
- mobile menu
- меню пользователя (если авторизован)
