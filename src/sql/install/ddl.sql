delimiter;

create table if not exists `mail_otp_rate_limit` (
    `login` varchar(255) not null,
    `error_count` int not null default 0,
    `last_mail_send` timestamp null default current_timestamp(),
    primary key (`login`)
);



create table if not exists `vm_application_states` (
    `id` int not null ,
    `name` varchar(255) not null,
    primary key (`id`)
);

insert ignore into `vm_application_states` (`id`, `name`) values
(-2, 'Zurückgezogen'),
(-1, 'Entwurf'),
(0, 'Anfrage'),
(1, 'Eingereicht'),
(2, 'Angenommen'),
(3, 'Abgelehnt');

/* Auswahllisten für das Kandidaturformular; Inhalte werden vom Admin gepflegt (siehe README.md) */

create table if not exists `vm_application_wahlgruppen` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application_unterwahlgruppen` (
    `id` varchar(50) not null,
    `wahlgruppe` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`),
    constraint `fk_vm_application_unterwahlgruppe` foreign key (`wahlgruppe`)
        references `vm_application_wahlgruppen`(`id`)
        on update cascade on delete cascade
);

create table if not exists `vm_application_funktionen` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application_beschaeftigte` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application_bezirke` (
    `id` varchar(50) not null,
    `name` varchar(255) not null,
    `sortierung` int not null default 0,
    primary key (`id`)
);

create table if not exists `vm_application` (
    `email` varchar(255) not null,
    `state` integer default 0,
    `created_at` timestamp null default current_timestamp(),
    `updated_at` timestamp null default current_timestamp() on update current_timestamp(),
    constraint `fk_vm_application_state` foreign key (`state`) references `vm_application_states`(`id`) 
    on update cascade on delete restrict,
    `form` json not null,
    primary key (`email`)
);