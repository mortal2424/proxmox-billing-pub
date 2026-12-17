INSERT INTO managed_service_plans(kind,code,title,vcpu,ram_mib,disk_gib)
VALUES ('shares','nas','Файловое хранилище',2,1536,3),('objects','nas','Объектное хранилище',2,1536,3)
ON DUPLICATE KEY UPDATE code=VALUES(code);
