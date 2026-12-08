<?php
/**
 * 兆远物流调度系统 - 数据库连接与初始化
 *
 * 首次访问时自动创建 SQLite 数据库、业务表及初始数据。
 */

declare(strict_types=1);

/**
 * 获取全局 PDO 连接（单例）。
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $needInit = true;
    try {
        $check = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'users'");
        $check->execute();
        $found = $check->fetchColumn();
        $needInit = ((int)$found === 0);
    } catch (Throwable $ex) {
        $needInit = true;
    }

    if ($needInit) {
        db_create_schema($pdo);
        db_seed_data($pdo);
    }

    return $pdo;
}

/**
 * 建表。
 */
function db_create_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            display_name TEXT NOT NULL,
            role TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS carriers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            carrier_id TEXT NOT NULL UNIQUE,
            carrier_name TEXT NOT NULL,
            contact TEXT NOT NULL,
            phone TEXT NOT NULL,
            settle_cycle TEXT NOT NULL,
            status TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS customers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_no TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            contact TEXT NOT NULL,
            phone TEXT NOT NULL,
            monthly_quota REAL NOT NULL DEFAULT 0,
            coop_years INTEGER NOT NULL DEFAULT 0,
            region TEXT NOT NULL,
            status TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS receivers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            receiver_name TEXT NOT NULL,
            phone TEXT NOT NULL,
            city TEXT NOT NULL,
            customer_no TEXT NOT NULL,
            address TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS waybills (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            waybill_no TEXT NOT NULL UNIQUE,
            origin TEXT NOT NULL,
            destination TEXT NOT NULL,
            carrier_id TEXT NOT NULL,
            carrier_name TEXT NOT NULL,
            weight REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL,
            depart_time TEXT NOT NULL,
            customer_no TEXT NOT NULL,
            customer_name TEXT NOT NULL,
            cargo TEXT NOT NULL,
            plate_no TEXT NOT NULL,
            driver_name TEXT NOT NULL,
            freight REAL NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS vehicles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            plate_no TEXT NOT NULL UNIQUE,
            vehicle_type TEXT NOT NULL,
            driver_name TEXT NOT NULL,
            route TEXT NOT NULL,
            load_capacity REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL,
            last_maintain TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS drivers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            emp_no TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            license_type TEXT NOT NULL,
            fleet TEXT NOT NULL,
            hire_date TEXT NOT NULL,
            status TEXT NOT NULL,
            phone TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS settlements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            settle_no TEXT NOT NULL UNIQUE,
            carrier_id TEXT NOT NULL,
            carrier_name TEXT NOT NULL,
            period TEXT NOT NULL,
            freight REAL NOT NULL DEFAULT 0,
            fuel_subsidy REAL NOT NULL DEFAULT 0,
            deduction REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL,
            settle_date TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS exceptions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            exception_no TEXT NOT NULL UNIQUE,
            waybill_no TEXT NOT NULL,
            type TEXT NOT NULL,
            reported_at TEXT NOT NULL,
            progress TEXT NOT NULL,
            handler TEXT NOT NULL,
            remark TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )"
    );
}

/**
 * 写入初始业务数据。
 */
function db_seed_data(PDO $pdo): void
{
    $pdo->beginTransaction();

    try {
        $check = $pdo->prepare('SELECT COUNT(*) FROM users');
        $check->execute();
        $userCount = (int)$check->fetchColumn();
        if ($userCount > 0) {
            $pdo->commit();
            return;
        }

        // 调度账号
        $users = [
            ['admin@zhaoyuan-log.cn', 'Zylog@2026', '周振宇', '系统管理员', '2025-11-01 08:30:00'],
            ['wang.haitao@zhaoyuan-log.cn', 'Zylog@2026', '王海涛', '调度主管', '2025-11-04 09:10:00'],
            ['lin.xiaojing@zhaoyuan-log.cn', 'Zylog@2026', '林晓静', '客服专员', '2025-12-02 10:25:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password, display_name, role, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($users as $row) {
            $stmt->execute([
                $row[0],
                password_hash($row[1], PASSWORD_DEFAULT),
                $row[2],
                $row[3],
                $row[4],
            ]);
        }

        // 承运商
        $carriers = [
            ['ZY-C01', '杭州顺达运输有限公司', '陈立群', '057188126640', '月结30天', '合作中', '2025-11-01 09:00:00'],
            ['ZY-C02', '宁波甬安物流有限公司', '邵建平', '057487632218', '月结45天', '合作中', '2025-11-01 09:00:00'],
            ['ZY-C03', '金华恒通货运有限公司', '吴德海', '057982315570', '月结30天', '合作中', '2025-11-02 10:20:00'],
            ['ZY-C04', '绍兴越达供应链有限公司', '沈国平', '057588623145', '月结60天', '合作中', '2025-11-02 10:20:00'],
            ['ZY-C05', '嘉兴嘉运汽车运输有限公司', '徐美华', '057382079931', '月结30天', '合作中', '2025-11-05 14:00:00'],
            ['ZY-C06', '台州海翔物流有限公司', '罗永强', '057688514402', '月结45天', '暂停合作', '2025-11-05 14:00:00'],
            ['ZY-C07', '温州瓯通运输有限公司', '郑小峰', '057786931180', '月结30天', '合作中', '2025-11-08 11:15:00'],
            ['ZY-C08', '湖州南太湖运输有限公司', '钱志明', '057226783365', '月结60天', '合作中', '2025-11-08 11:15:00'],
            ['ZY-C09', '衢州衢通货运有限公司', '毛建国', '057030217784', '月结30天', '合作中', '2025-12-01 09:40:00'],
            ['ZY-C10', '丽水瓯江物流有限公司', '叶春林', '057821369905', '月结45天', '合作中', '2025-12-01 09:40:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO carriers (carrier_id, carrier_name, contact, phone, settle_cycle, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($carriers as $row) {
            $stmt->execute($row);
        }

        // 客户
        $customers = [
            ['ZY-KH-1001', '浙江华瑞纺织品有限公司', '李文静', '13858126640', 380000.00, 6, '杭州萧山', '正常', '2025-11-03 09:20:00'],
            ['ZY-KH-1002', '宁波金塑新材料股份有限公司', '张宏伟', '13905742218', 520000.00, 8, '宁波北仑', '正常', '2025-11-03 09:20:00'],
            ['ZY-KH-1003', '金华万佳五金制品有限公司', '陈晓东', '13757984421', 260000.00, 4, '金华永康', '正常', '2025-11-06 10:05:00'],
            ['ZY-KH-1004', '绍兴柯桥印染集团有限公司', '王丽娟', '13657508832', 640000.00, 11, '绍兴柯桥', '战略客户', '2025-11-06 10:05:00'],
            ['ZY-KH-1005', '嘉兴禾丰食品有限公司', '周建明', '13557326679', 180000.00, 3, '嘉兴秀洲', '正常', '2025-11-12 15:30:00'],
            ['ZY-KH-1006', '台州精工机电有限公司', '孙国良', '13357682214', 310000.00, 5, '台州温岭', '正常', '2025-11-12 15:30:00'],
            ['ZY-KH-1007', '温州瓯海鞋业有限公司', '林海燕', '13257769083', 220000.00, 7, '温州瓯海', '正常', '2025-12-03 09:50:00'],
            ['ZY-KH-1008', '湖州织里童装产业园', '沈志伟', '13157235546', 450000.00, 9, '湖州吴兴', '战略客户', '2025-12-03 09:50:00'],
            ['ZY-KH-1009', '衢州明辉化工有限公司', '郑建军', '13057021178', 280000.00, 2, '衢州高新', '额度预警', '2026-01-08 11:20:00'],
            ['ZY-KH-1010', '丽水青田石雕贸易有限公司', '叶文斌', '18957883362', 150000.00, 4, '丽水青田', '正常', '2026-01-08 11:20:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO customers (customer_no, name, contact, phone, monthly_quota, coop_years, region, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($customers as $row) {
            $stmt->execute($row);
        }

        // 收货点
        $receivers = [
            ['杭州萧山仓收货组', '13858126640', '杭州', 'ZY-KH-1001', '杭州市萧山区新街街道盛安路 88 号', '2025-11-03 09:30:00'],
            ['宁波北仑集散中心', '13905742218', '宁波', 'ZY-KH-1002', '宁波市北仑区大碶街道横杨路 16 号', '2025-11-03 09:30:00'],
            ['永康五金城 3 号库', '13757984421', '金华', 'ZY-KH-1003', '金华市永康市经济开发区金都路 208 号', '2025-11-06 10:10:00'],
            ['柯桥印染园区东门', '13657508832', '绍兴', 'ZY-KH-1004', '绍兴市柯桥区滨海工业区兴滨路 66 号', '2025-11-06 10:10:00'],
            ['嘉兴秀洲冷链仓', '13557326679', '嘉兴', 'ZY-KH-1005', '嘉兴市秀洲区王店镇嘉海公路 1288 号', '2025-11-12 15:35:00'],
            ['温岭机电园收货处', '13357682214', '台州', 'ZY-KH-1006', '台州市温岭市东部新区金塘北路 21 号', '2025-11-12 15:35:00'],
            ['瓯海鞋业园 B 区', '13257769083', '温州', 'ZY-KH-1007', '温州市瓯海区娄桥街道今汇路 9 号', '2025-12-03 09:55:00'],
            ['织里童装城物流区', '13157235546', '湖州', 'ZY-KH-1008', '湖州市吴兴区织里镇童装城大道 168 号', '2025-12-03 09:55:00'],
            ['衢州高新化工仓', '13057021178', '衢州', 'ZY-KH-1009', '衢州市柯城区高新园区华荫北路 5 号', '2026-01-08 11:25:00'],
            ['青田石雕城收货点', '18957883362', '丽水', 'ZY-KH-1010', '丽水市青田县山口镇石雕城 2 栋', '2026-01-08 11:25:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO receivers (receiver_name, phone, city, customer_no, address, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($receivers as $row) {
            $stmt->execute($row);
        }

        // 司机档案（入职日期均早于本人首次出车日期）
        $drivers = [
            ['ZY-D001', '张建国', 'A2', '杭州车队', '2025-10-20', '在职', '13857120011', '2025-11-01 09:00:00'],
            ['ZY-D002', '李长顺', 'A2', '宁波车队', '2025-10-25', '在职', '13805740022', '2025-11-01 09:00:00'],
            ['ZY-D003', '王德发', 'A2', '金华车队', '2025-10-20', '在职', '13857980033', '2025-11-02 09:00:00'],
            ['ZY-D004', '陈志强', 'B2', '绍兴车队', '2025-11-01', '在职', '13857500044', '2025-11-02 09:00:00'],
            ['ZY-D005', '刘卫东', 'A2', '嘉兴车队', '2025-11-20', '在职', '13857320055', '2025-11-05 09:00:00'],
            ['ZY-D006', '赵春林', 'A2', '台州车队', '2025-12-15', '在职', '13857680066', '2025-11-05 09:00:00'],
            ['ZY-D007', '孙立新', 'B2', '温州车队', '2025-12-15', '在职', '13857760077', '2025-11-08 09:00:00'],
            ['ZY-D008', '周国平', 'A2', '湖州车队', '2026-01-05', '在职', '13857230088', '2025-11-08 09:00:00'],
            ['ZY-D009', '吴建华', 'B2', '衢州车队', '2026-01-20', '在职', '13857020099', '2025-12-01 09:00:00'],
            ['ZY-D010', '郑海峰', 'A2', '丽水车队', '2026-02-01', '休假', '13857880100', '2025-12-01 09:00:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO drivers (emp_no, name, license_type, fleet, hire_date, status, phone, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($drivers as $row) {
            $stmt->execute($row);
        }

        // 运单（运单号日期段与受理日期一致；计费重量均不超过所配车辆核定载重）
        $waybills = [
            ['ZY2025110201', '杭州', '宁波', 'ZY-C01', '杭州顺达运输有限公司', 28.5, '已签收', '2025-11-03 08:20', 'ZY-KH-1002', '宁波金塑新材料股份有限公司', '塑料粒子', '浙A·7F392', '张建国', 3200.00, '2025-11-02 16:40:00'],
            ['ZY2025110502', '金华', '杭州', 'ZY-C03', '金华恒通货运有限公司', 16.8, '已签收', '2025-11-06 06:50', 'ZY-KH-1003', '金华万佳五金制品有限公司', '五金配件', '浙G·9M206', '王德发', 1850.00, '2025-11-05 15:10:00'],
            ['ZY2025111703', '绍兴', '嘉兴', 'ZY-C04', '绍兴越达供应链有限公司', 11.2, '已签收', '2025-11-18 07:30', 'ZY-KH-1004', '绍兴柯桥印染集团有限公司', '印染助剂', '浙D·5P718', '陈志强', 1460.00, '2025-11-17 17:20:00'],
            ['ZY2025120404', '宁波', '金华', 'ZY-C02', '宁波甬安物流有限公司', 17.4, '已签收', '2025-12-05 08:05', 'ZY-KH-1001', '浙江华瑞纺织品有限公司', '纺织面料', '浙B·3K851', '李长顺', 2680.00, '2025-12-04 14:50:00'],
            ['ZY2025122005', '嘉兴', '湖州', 'ZY-C05', '嘉兴嘉运汽车运输有限公司', 9.6, '已签收', '2025-12-21 09:10', 'ZY-KH-1005', '嘉兴禾丰食品有限公司', '冷冻食品', '浙F·2R640', '刘卫东', 1280.00, '2025-12-20 16:30:00'],
            ['ZY2026010806', '台州', '温州', 'ZY-C06', '台州海翔物流有限公司', 19.4, '已签收', '2026-01-09 07:45', 'ZY-KH-1006', '台州精工机电有限公司', '机电设备', '浙J·8T325', '赵春林', 2380.00, '2026-01-08 15:00:00'],
            ['ZY2026012307', '温州', '丽水', 'ZY-C07', '温州瓯通运输有限公司', 13.5, '已签收', '2026-01-24 08:40', 'ZY-KH-1007', '温州瓯海鞋业有限公司', '成品鞋', '浙C·6U904', '孙立新', 1620.00, '2026-01-23 16:20:00'],
            ['ZY2026021008', '湖州', '杭州', 'ZY-C08', '湖州南太湖运输有限公司', 24.7, '已签收', '2026-02-11 06:30', 'ZY-KH-1008', '湖州织里童装产业园', '童装成衣', '浙E·4V173', '周国平', 2980.00, '2026-02-10 14:40:00'],
            ['ZY2026022509', '衢州', '金华', 'ZY-C09', '衢州衢通货运有限公司', 17.3, '已签收', '2026-02-26 07:55', 'ZY-KH-1009', '衢州明辉化工有限公司', '化工原料', '浙H·1W582', '吴建华', 2120.00, '2026-02-25 15:30:00'],
            ['ZY2026031310', '丽水', '温州', 'ZY-C10', '丽水瓯江物流有限公司', 15.0, '已签收', '2026-03-14 08:15', 'ZY-KH-1010', '丽水青田石雕贸易有限公司', '石雕工艺品', '浙K·7X419', '郑海峰', 1760.00, '2026-03-13 16:10:00'],
            ['ZY2026032711', '杭州', '绍兴', 'ZY-C01', '杭州顺达运输有限公司', 11.8, '已签收', '2026-03-28 09:25', 'ZY-KH-1004', '绍兴柯桥印染集团有限公司', '印染设备配件', '浙A·2Y637', '张建国', 1380.00, '2026-03-27 17:00:00'],
            ['ZY2026041512', '宁波', '台州', 'ZY-C02', '宁波甬安物流有限公司', 24.6, '已签收', '2026-04-16 07:10', 'ZY-KH-1006', '台州精工机电有限公司', '精密铸件', '浙B·5Z864', '李长顺', 3060.00, '2026-04-15 15:45:00'],
            ['ZY2026050613', '金华', '宁波', 'ZY-C03', '金华恒通货运有限公司', 20.8, '已签收', '2026-05-07 08:35', 'ZY-KH-1003', '金华万佳五金制品有限公司', '金属制品', '浙G·9M206', '王德发', 2540.00, '2026-05-06 16:05:00'],
            ['ZY2026052114', '嘉兴', '绍兴', 'ZY-C05', '嘉兴嘉运汽车运输有限公司', 10.5, '已签收', '2026-05-22 09:00', 'ZY-KH-1005', '嘉兴禾丰食品有限公司', '冷藏食品', '浙F·2R640', '刘卫东', 1240.00, '2026-05-21 15:20:00'],
            ['ZY2026060915', '温州', '杭州', 'ZY-C07', '温州瓯通运输有限公司', 14.6, '已签收', '2026-06-10 06:45', 'ZY-KH-1007', '温州瓯海鞋业有限公司', '鞋类成品', '浙C·6U904', '孙立新', 2260.00, '2026-06-09 14:30:00'],
            ['ZY2026062416', '湖州', '嘉兴', 'ZY-C08', '湖州南太湖运输有限公司', 21.9, '已签收', '2026-06-25 07:50', 'ZY-KH-1008', '湖州织里童装产业园', '童装面料', '浙E·4V173', '周国平', 2480.00, '2026-06-24 16:40:00'],
            ['ZY2026071117', '衢州', '杭州', 'ZY-C09', '衢州衢通货运有限公司', 14.2, '异常滞留', '2026-07-12 08:10', 'ZY-KH-1009', '衢州明辉化工有限公司', '化工助剂', '浙H·1W582', '吴建华', 1980.00, '2026-07-11 15:55:00'],
            ['ZY2026072918', '丽水', '金华', 'ZY-C10', '丽水瓯江物流有限公司', 16.5, '已签收', '2026-07-30 07:35', 'ZY-KH-1010', '丽水青田石雕贸易有限公司', '石雕板材', '浙K·7X419', '郑海峰', 2040.00, '2026-07-29 16:15:00'],
            ['ZY2026081419', '杭州', '宁波', 'ZY-C01', '杭州顺达运输有限公司', 30.2, '运输中', '2026-08-15 06:20', 'ZY-KH-1002', '宁波金塑新材料股份有限公司', '塑料粒子', '浙A·7F392', '张建国', 3420.00, '2026-08-14 15:00:00'],
            ['ZY2026083020', '绍兴', '台州', 'ZY-C04', '绍兴越达供应链有限公司', 11.6, '已签收', '2026-08-31 08:55', 'ZY-KH-1004', '绍兴柯桥印染集团有限公司', '印染成品布', '浙D·5P718', '陈志强', 2860.00, '2026-08-30 17:10:00'],
            ['ZY2026091121', '金华', '温州', 'ZY-C03', '金华恒通货运有限公司', 19.8, '运输中', '2026-09-12 07:05', 'ZY-KH-1003', '金华万佳五金制品有限公司', '五金工具', '浙G·9M206', '王德发', 2320.00, '2026-09-11 14:45:00'],
            ['ZY2026091722', '嘉兴', '湖州', 'ZY-C05', '嘉兴嘉运汽车运输有限公司', 11.7, '待发车', '2026-09-18 08:00', 'ZY-KH-1005', '嘉兴禾丰食品有限公司', '冷链食品', '浙F·2R640', '刘卫东', 1320.00, '2026-09-17 16:30:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO waybills (waybill_no, origin, destination, carrier_id, carrier_name, weight, status, depart_time, customer_no, customer_name, cargo, plate_no, driver_name, freight, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($waybills as $row) {
            $stmt->execute($row);
        }

        // 车辆（状态与当前最新运单一致）
        $vehicles = [
            ['浙A·7F392', '重型半挂牵引车', '张建国', '杭州—宁波', 32.0, '在途', '2026-08-02', '2025-11-01 09:10:00'],
            ['浙B·3K851', '厢式货车', '李长顺', '宁波—金华', 18.0, '空闲', '2026-07-19', '2025-11-01 09:10:00'],
            ['浙G·9M206', '重型仓栅车', '王德发', '金华—杭州', 25.0, '在途', '2026-09-03', '2025-11-02 09:10:00'],
            ['浙D·5P718', '冷藏车', '陈志强', '绍兴—嘉兴', 12.0, '空闲', '2026-08-26', '2025-11-02 09:10:00'],
            ['浙F·2R640', '厢式货车', '刘卫东', '嘉兴—湖州', 18.0, '空闲', '2026-09-15', '2025-11-05 09:10:00'],
            ['浙J·8T325', '重型半挂牵引车', '赵春林', '台州—温州', 32.0, '空闲', '2026-08-11', '2025-11-05 09:10:00'],
            ['浙C·6U904', '厢式货车', '孙立新', '温州—丽水', 15.0, '空闲', '2026-07-28', '2025-11-08 09:10:00'],
            ['浙E·4V173', '重型仓栅车', '周国平', '湖州—杭州', 25.0, '空闲', '2026-09-08', '2025-11-08 09:10:00'],
            ['浙H·1W582', '厢式货车', '吴建华', '衢州—金华', 18.0, '在途', '2026-08-19', '2025-12-01 09:10:00'],
            ['浙K·7X419', '重型半挂牵引车', '郑海峰', '丽水—温州', 30.0, '停用', '2026-06-30', '2025-12-01 09:10:00'],
            ['浙A·2Y637', '冷藏车', '张建国', '杭州—绍兴', 12.0, '空闲', '2026-09-01', '2026-02-10 09:10:00'],
            ['浙B·5Z864', '重型仓栅车', '李长顺', '宁波—台州', 25.0, '空闲', '2026-08-07', '2026-02-10 09:10:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO vehicles (plate_no, vehicle_type, driver_name, route, load_capacity, status, last_maintain, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($vehicles as $row) {
            $stmt->execute($row);
        }

        // 结算对账：按承运商 + 结算期汇总已签收运单，账单运费与核销明细保持一致
        $settlementDeductions = [
            'ZY-C03|2026-05' => 600.00,
            'ZY-C10|2026-07' => 400.00,
        ];
        $settlementGroups = [];
        foreach ($waybills as $row) {
            if ($row[6] !== '已签收') {
                continue;
            }
            $period = substr((string)$row[7], 0, 7);
            $key = $row[3] . '|' . $period;
            if (!isset($settlementGroups[$key])) {
                $settlementGroups[$key] = [
                    'carrier_id' => $row[3],
                    'carrier_name' => $row[4],
                    'period' => $period,
                    'freight' => 0.0,
                ];
            }
            $settlementGroups[$key]['freight'] += (float)$row[13];
        }

        $settlements = [];
        $periodSeq = [];
        foreach ($settlementGroups as $key => $group) {
            $period = $group['period'];
            $periodSeq[$period] = ($periodSeq[$period] ?? 0) + 1;
            $freight = round($group['freight'], 2);
            $fuel = round($freight * 0.06, 2);
            $deduction = $settlementDeductions[$key] ?? 0.0;

            $status = '已结算';
            if ($period === '2026-08' || $period === '2026-07') {
                $status = '待审核';
            } elseif ($period === '2026-06' && $group['carrier_id'] === 'ZY-C08') {
                $status = '待审核';
            } elseif ($period === '2026-06' && $group['carrier_id'] === 'ZY-C07') {
                $status = '已挂账';
            } elseif ($period === '2026-05' && $group['carrier_id'] === 'ZY-C03') {
                $status = '争议中';
            }

            $settleDate = date('Y-m-d', strtotime($period . '-01 +1 month +19 days'));
            $createdAt = date('Y-m-d 10:15:00', strtotime($settleDate . ' -5 days'));

            $settlements[] = [
                'JS-' . $period . '-' . str_pad((string)$periodSeq[$period], 2, '0', STR_PAD_LEFT),
                $group['carrier_id'],
                $group['carrier_name'],
                $period,
                $freight,
                $fuel,
                $deduction,
                $status,
                $settleDate,
                $createdAt,
            ];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO settlements (settle_no, carrier_id, carrier_name, period, freight, fuel_subsidy, deduction, status, settle_date, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($settlements as $row) {
            $stmt->execute($row);
        }

        // 异常件（单号日期段与上报日期一致；说明与运单重量、核定载重及处理进度相符）
        $exceptions = [
            ['YC-2026-0125-01', 'ZY2026012307', '运输延误', '2026-01-25 14:20', '已闭环', '林晓静', '甬金高速诸暨段管制，延误 6 小时，已向客户报备。', '2026-01-25 14:30:00'],
            ['YC-2026-0315-01', 'ZY2026031310', '单证不符', '2026-03-15 09:40', '已闭环', '王海涛', '随车清单件数与运单相差 2 件，补开证明后放行。', '2026-03-15 09:50:00'],
            ['YC-2026-0417-01', 'ZY2026041512', '货物短少', '2026-04-17 16:10', '已闭环', '林晓静', '精密铸件短少 1 箱，承运商按保价赔付 4,800 元，赔款另行结算。', '2026-04-17 16:25:00'],
            ['YC-2026-0508-01', 'ZY2026050613', '外包装破损', '2026-05-08 08:35', '已闭环', '王海涛', '雨天装卸导致外箱受潮，客户验收后签收，扣款 600 元。', '2026-05-08 08:50:00'],
            ['YC-2026-0611-01', 'ZY2026060915', '温控异常', '2026-06-11 11:05', '已闭环', '林晓静', '冷藏车温度短时升至 9℃，开箱抽检合格后继续运输。', '2026-06-11 11:20:00'],
            ['YC-2026-0712-01', 'ZY2026071117', '车辆故障', '2026-07-12 19:30', '处理中', '王海涛', '车辆在龙游服务区抛锚，已调派浙G·9M206 接驳。', '2026-07-12 19:45:00'],
            ['YC-2026-0731-01', 'ZY2026072918', '客户拒收', '2026-07-31 10:15', '已闭环', '林晓静', '客户仓库盘点，改约 8 月 2 日送货，产生压车费 400 元。', '2026-07-31 10:30:00'],
            ['YC-2026-0815-01', 'ZY2026081419', '在途滞留', '2026-08-15 21:40', '处理中', '王海涛', '宁波北仑港区排队，车辆滞留待卸，预计次日 9 时进场。', '2026-08-15 21:55:00'],
            ['YC-2026-0912-01', 'ZY2026091121', '路线偏离', '2026-09-12 15:25', '待处理', '林晓静', 'GPS 显示车辆偏离申报路线 12 公里，待司机说明原因。', '2026-09-12 15:40:00'],
            ['YC-2026-0917-01', 'ZY2026091722', '单证不符', '2026-09-17 17:05', '已闭环', '王海涛', '装车复磅 11.7 吨，与运单计费重量一致；原称重单误将核定载重登记为 11 吨，已按 18 吨更正后放行。', '2026-09-17 17:20:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO exceptions (exception_no, waybill_no, type, reported_at, progress, handler, remark, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($exceptions as $row) {
            $stmt->execute($row);
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
