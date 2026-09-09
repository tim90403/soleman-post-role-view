=== Soleman Post Role View ===
Contributors: soleman
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

依使用者角色控制文章在前台的可見性，支援自訂文章類型、Elementor Loop，以及快速編輯／批次編輯。

== Description ==

在文章編輯畫面提供類似分類的角色勾選清單。勾選的角色可在前台看到該內容；未勾選的角色看不到，包含一般 WP_Query 與 Elementor Loop。未勾選任何角色時，所有人皆可閱覽。

功能：

* 可套用到網站現有的 post type，包含其他外掛建立的自訂文章類型
* 可在設定頁指定哪些使用者角色能出現在勾選清單
* 編輯畫面提供類似分類的複選清單，並額外提供「訪客」
* 前台依角色過濾內容，涵蓋一般查詢、Elementor Loop、WooCommerce 與 Jet Woo Builder
* 文章列表支援 Quick Edit 與 Bulk Edit
* 無權限時仍開啟該網址，並顯示「無權限閱覽」
* 管理員前台不受限制；後台編輯與列表不會過濾

== Installation ==

1. 將外掛上傳到 `/wp-content/plugins/soleman-post-role-view/`
2. 在 WordPress 後台啟用此外掛
3. 到「設定 → 文章角色可見性」勾選要套用的文章類型，以及可勾選的角色
4. 編輯文章時，在側邊「可見角色」勾選可觀看的角色

== Changelog ==

= 1.1.2 =
* 改為一次查出不可見文章後套用 post__not_in，並快取結果供後續 Loop 與 taxonomy filter 重用

= 1.1.1 =
* 修正 Elementor Loop 等前台查詢因 tax_query INNER JOIN 而得到空結果

= 1.1.0 =
* 設定頁可指定哪些使用者角色能出現在文章勾選清單

= 1.0.1 =
* 加強 REST、oEmbed、預覽參數與角色 term 的安全防護

= 1.0.0 =
* 初版
