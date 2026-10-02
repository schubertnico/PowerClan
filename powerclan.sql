-- PowerClan Database Schema
-- Version 2.4 (PHP 8.4 · Bootstrap 5.3)
-- MIT License
--
-- Einzige Quelle des Schemas: install.php legt die Tabellen aus dieser Datei
-- an, update.php ergänzt bei bestehenden Installationen, was hier neu ist.

DROP TABLE IF EXISTS pc_config;
DROP TABLE IF EXISTS pc_members;
DROP TABLE IF EXISTS pc_news;
DROP TABLE IF EXISTS pc_wars;
DROP TABLE IF EXISTS pc_login_attempts;

CREATE TABLE pc_config (
   id int(11) NOT NULL auto_increment,
   clanname varchar(150) NOT NULL,
   clantag varchar(10) NOT NULL,
   url varchar(250) NOT NULL,
   serverpath varchar(250) NOT NULL DEFAULT '',
   header varchar(200) NOT NULL,
   footer varchar(200) NOT NULL,
   tablebg1 varchar(7) NOT NULL DEFAULT '',
   tablebg2 varchar(7) NOT NULL DEFAULT '',
   tablebg3 varchar(7) NOT NULL DEFAULT '',
   clrwon varchar(7) NOT NULL DEFAULT '',
   clrdraw varchar(7) NOT NULL DEFAULT '',
   clrlost varchar(7) NOT NULL DEFAULT '',
   newslimit int(2) NOT NULL,
   warlimit int(2) NOT NULL,
   leagues varchar(1000) NOT NULL DEFAULT 'Freundschaftsspiel\nTraining\nLiga\nTurnier',
   mail_from varchar(200) NOT NULL DEFAULT '',
   PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pc_members (
   id int(11) NOT NULL auto_increment,
   nick varchar(100) NOT NULL,
   email varchar(200) NOT NULL,
   password varchar(255) NOT NULL,
   work varchar(200) NOT NULL,
   realname varchar(250) NOT NULL,
   icq int(10) DEFAULT '0' NOT NULL,
   homepage varchar(250) NOT NULL,
   age int(2) DEFAULT '0' NOT NULL,
   hardware text NOT NULL,
   info text NOT NULL,
   pic varchar(250) NOT NULL,
   member_add enum('YES','NO') DEFAULT 'NO' NOT NULL,
   member_edit enum('YES','NO') DEFAULT 'NO' NOT NULL,
   member_del enum('YES','NO') DEFAULT 'NO' NOT NULL,
   news_add enum('YES','NO') DEFAULT 'NO' NOT NULL,
   news_edit enum('YES','NO') DEFAULT 'NO' NOT NULL,
   news_del enum('YES','NO') DEFAULT 'NO' NOT NULL,
   wars_add enum('YES','NO') DEFAULT 'NO' NOT NULL,
   wars_edit enum('YES','NO') DEFAULT 'NO' NOT NULL,
   wars_del enum('YES','NO') DEFAULT 'NO' NOT NULL,
   superadmin enum('YES','NO') DEFAULT 'NO' NOT NULL,
   discord varchar(100) NOT NULL DEFAULT '',
   show_email enum('YES','NO') DEFAULT 'NO' NOT NULL,
   pw_changed int(11) NOT NULL DEFAULT 0,
   PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE pc_news (
   id int(11) NOT NULL auto_increment,
   time bigint NOT NULL DEFAULT 0,
   userid int(11) NOT NULL,
   nick varchar(100) NOT NULL,
   email varchar(250) NOT NULL,
   title varchar(150) NOT NULL,
   text text NOT NULL,
   PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pc_wars (
   id int(11) NOT NULL auto_increment,
   enemy varchar(150) NOT NULL,
   enemy_tag varchar(10) NOT NULL,
   homepage varchar(250) NOT NULL,
   league varchar(150) NOT NULL,
   map1 varchar(100) NOT NULL,
   map2 varchar(100) NOT NULL,
   map3 varchar(100) NOT NULL,
   time bigint NOT NULL DEFAULT 0,
   report text NOT NULL,
   res1 varchar(50) NOT NULL,
   res2 varchar(50) NOT NULL,
   res3 varchar(50) NOT NULL,
   screen1 varchar(200) NOT NULL,
   screen2 varchar(200) NOT NULL,
   screen3 varchar(200) NOT NULL,
   PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fehlgeschlagene Anmeldungen für die Drossel im Adminbereich (je IP und je E-Mail)
CREATE TABLE pc_login_attempts (
   id int(11) NOT NULL auto_increment,
   ip varchar(45) NOT NULL,
   email varchar(200) NOT NULL DEFAULT '',
   time int(11) NOT NULL,
   PRIMARY KEY (id),
   KEY ip_time (ip, time),
   KEY email_time (email, time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default configuration
INSERT INTO pc_config (clanname, clantag, url, header, footer, newslimit, warlimit)
VALUES('PowerClan', 'PC', '', 'header.pc', 'footer.pc', '10', '10');

-- Default admin user (password: admin123 - CHANGE THIS!)
-- Nur für die manuelle Installation ohne install.php: install.php legt
-- stattdessen einen eigenen Superadmin mit selbst gewähltem Passwort an.
-- Password hash generated with password_hash('admin123', PASSWORD_DEFAULT)
INSERT INTO pc_members (nick, email, password, work, realname, icq, homepage, age, hardware, info, pic, member_add, member_edit, member_del, news_add, news_edit, news_del, wars_add, wars_edit, wars_del, superadmin)
VALUES('Admin', 'admin@example.com', '$2y$12$Y1vPCUVZpvst3iXStuedLO3iz1otWPBgb8mk/01udu9VtqCaCC9oS', 'Webmaster', '', 0, '', 0, '', '', '', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES', 'YES');
