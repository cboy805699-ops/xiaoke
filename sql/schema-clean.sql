-- 销课云 v2 干净库结构（从旧库提取，仅保留业务必需表）
-- 生成方式：python tools/build_clean_schema.py
-- 注意：本文件只有 CREATE TABLE，没有任何历史数据；建库后再执行插件 install() 与种子脚本。

SET NAMES utf8mb4;

CREATE TABLE `banners` (
  `id` int NOT NULL,
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '标题',
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '描述',
  `image_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '图片路径',
  `link_url` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '跳转链接',
  `sort_order` int NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='轮播图表';

CREATE TABLE `booking_form_fields` (
  `id` int NOT NULL,
  `field_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '字段名称',
  `field_label` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '字段标签',
  `field_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '字段类型',
  `options` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '选项',
  `is_required` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否必填',
  `sort_order` int NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '归属校区(0=全校通用)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='预约表单配置表';

CREATE TABLE `booking_records` (
  `id` int NOT NULL,
  `form_data` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '表单数据',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态',
  `remark` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '备注',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_viewed` tinyint(1) DEFAULT '0' COMMENT '是否已查看',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='预约记录表';

CREATE TABLE `checkin_records` (
  `id` int NOT NULL,
  `task_id` int NOT NULL COMMENT '任务ID',
  `student_id` int NOT NULL COMMENT '学生ID',
  `checkin_date` date NOT NULL COMMENT '打卡日期',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '打卡内容',
  `image_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '图片路径',
  `video_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '视频路径',
  `is_makeup` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否补卡',
  `rating` tinyint(1) DEFAULT NULL COMMENT '评级',
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '老师点评',
  `comment_by` int DEFAULT NULL COMMENT '点评老师ID',
  `comment_at` datetime DEFAULT NULL COMMENT '点评时间',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `score` int DEFAULT NULL COMMENT '评分分数',
  `image_path2` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '图片2',
  `image_path3` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '图片3',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='打卡记录表';

CREATE TABLE `checkin_tasks` (
  `id` int NOT NULL,
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '任务标题',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '任务描述',
  `days` int NOT NULL DEFAULT '7' COMMENT '打卡天数',
  `start_date` date NOT NULL COMMENT '开始日期',
  `end_date` date NOT NULL COMMENT '结束日期',
  `cover_image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '封面图片',
  `example_video` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '示例视频',
  `creator_id` int NOT NULL COMMENT '创建者ID',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `participant_students` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '参与学生ID列表',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID',
  `rest_dates` text COLLATE utf8mb4_unicode_ci COMMENT '休息日日期JSON数组',
  `allow_makeup` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否允许补卡（1允许 0不允许）',
  `ended_at` datetime DEFAULT NULL COMMENT '任务结束时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='打卡任务表';

CREATE TABLE `class_notices` (
  `id` int NOT NULL,
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '通知标题',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '通知内容',
  `status` tinyint(1) DEFAULT '1' COMMENT '状态：1-启用 0-禁用',
  `is_top` tinyint(1) DEFAULT '0' COMMENT '是否置顶',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='班级通知表';

CREATE TABLE `class_times` (
  `id` int NOT NULL,
  `day_of_week` tinyint(1) NOT NULL COMMENT '星期几：1-7 对应周一到周日',
  `start_time` time NOT NULL COMMENT '开始时间',
  `end_time` time NOT NULL COMMENT '结束时间',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：0-禁用 1-启用',
  `max_students` int NOT NULL DEFAULT '50' COMMENT '同一课程+老师下该时段可容纳学生数，0为不限',
  `label` varchar(100) NOT NULL DEFAULT '' COMMENT '时段名称（可选，区分同一时间的多个班，如美术/音乐/书法）',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='上课时间配置表';

CREATE TABLE `commission_settings` (
  `id` int NOT NULL,
  `role_type` tinyint(1) NOT NULL COMMENT '角色类型',
  `commission_type` tinyint(1) NOT NULL COMMENT '佣金类型',
  `commission_value` decimal(10,2) NOT NULL COMMENT '佣金值',
  `commission_lessons` int DEFAULT '0' COMMENT '课时奖励数',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='佣金设置表';

CREATE TABLE `commission_withdrawals` (
  `id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0',
  `user_id` int NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0待审核 1已通过待打款 2已拒绝 3已打款',
  `payee_name` varchar(50) NOT NULL DEFAULT '',
  `payee_account` varchar(100) NOT NULL DEFAULT '',
  `payee_channel` varchar(40) NOT NULL DEFAULT '' COMMENT '支付宝/微信/银行卡等',
  `apply_remark` varchar(255) DEFAULT NULL,
  `reject_reason` varchar(255) DEFAULT NULL,
  `reviewed_by` int DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `paid_by` int DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `voucher_path` varchar(255) DEFAULT NULL,
  `voucher_url` varchar(512) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='佣金提现申请';

CREATE TABLE `commissions` (
  `id` int NOT NULL,
  `referrer_id` int NOT NULL COMMENT '推荐人ID',
  `referral_id` int NOT NULL COMMENT '推荐关系ID',
  `amount` decimal(10,2) NOT NULL COMMENT '佣金金额',
  `lessons` int DEFAULT '0' COMMENT '课时奖励',
  `type` tinyint(1) NOT NULL COMMENT '类型',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '状态',
  `settled_at` datetime DEFAULT NULL COMMENT '结算时间',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='佣金记录表';

CREATE TABLE `consumption_records` (
  `id` int NOT NULL,
  `user_id` int NOT NULL COMMENT '用户ID',
  `amount` decimal(10,2) NOT NULL COMMENT '消费金额',
  `type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '消费类型',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '消费描述',
  `create_time` datetime NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='消费记录表';

CREATE TABLE `copybook_categories` (
  `id` int NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '分类名称',
  `slug` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '标识',
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='字帖分类';

CREATE TABLE `copybook_char_library` (
  `id` int NOT NULL,
  `category_id` int NOT NULL,
  `hanzi` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '汉字',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='字帖字库';

CREATE TABLE `copybooks` (
  `id` int NOT NULL,
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '字帖名称',
  `category_id` int NOT NULL DEFAULT '1' COMMENT '分类ID',
  `type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1生成字帖 2上传文件字帖',
  `preset_char` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '首字示范',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '练习文字',
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '上传文件路径',
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '上传文件原始名',
  `cols` int NOT NULL DEFAULT '10' COMMENT '每行格数',
  `rows_per_char` int NOT NULL DEFAULT '2' COMMENT '每字练习行数',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1启用 0停用',
  `sort_order` int NOT NULL DEFAULT '0',
  `creator_id` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='字帖模板表';

CREATE TABLE `course_records` (
  `id` int NOT NULL COMMENT '销课记录ID',
  `student_id` int NOT NULL COMMENT '学生ID',
  `course_id` int NOT NULL DEFAULT '0' COMMENT '课程ID',
  `teacher_id` int NOT NULL COMMENT '操作人ID',
  `hours` decimal(5,2) NOT NULL DEFAULT '1.00' COMMENT '课时数',
  `amount` decimal(10,2) NOT NULL COMMENT '金额',
  `material_fee` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '教材费',
  `record_type` tinyint(1) NOT NULL COMMENT '记录类型：1-销课 2-充值 3-退款',
  `remark` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '备注',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `class_time_id` int DEFAULT NULL COMMENT '选择的上课时间ID',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='销课记录表';

CREATE TABLE `courses` (
  `id` int NOT NULL COMMENT '课程ID',
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '课程名称',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '课程描述',
  `price` decimal(10,2) NOT NULL COMMENT '课程单价（元/课时）',
  `course_points` int DEFAULT '1' COMMENT '上课积分',
  `duration` int NOT NULL DEFAULT '45' COMMENT '课时时长（分钟）',
  `total_lessons` int NOT NULL DEFAULT '0' COMMENT '总课时数',
  `teacher_id` int DEFAULT NULL COMMENT '授课老师ID',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：0-下架 1-上架',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  `course_type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '课程类型：1-常规 2-活动',
  `package_price` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '套餐价格',
  `class_time_ids` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '关联的上课时间ID(JSON数组)',
  `commission_per_lesson` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '每节课提成',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID',
  `category_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '课程归属类别，0=未分类'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='课程表';

CREATE TABLE `features` (
  `id` int UNSIGNED NOT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='系统功能定义';

CREATE TABLE `homework_reviews` (
  `id` int NOT NULL,
  `submission_id` int NOT NULL COMMENT '提交ID',
  `reviewer_id` int NOT NULL COMMENT '点评人ID',
  `message_type` tinyint(1) DEFAULT '1' COMMENT '消息类型：1-文字 2-图片 3-视频 4-音频 5-积分',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '文字内容',
  `file_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '文件路径',
  `points` int DEFAULT '0' COMMENT '积分',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='作业点评表';

CREATE TABLE `homework_submissions` (
  `id` int NOT NULL,
  `student_id` int NOT NULL COMMENT '学生ID',
  `course_id` int NOT NULL COMMENT '课程ID',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '文字说明',
  `images` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '图片JSON数组',
  `videos` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '视频JSON数组',
  `status` tinyint(1) DEFAULT '0' COMMENT '状态：0-待点评 1-已点评',
  `submitted_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='作业提交表';

CREATE TABLE `homeworks` (
  `id` int NOT NULL COMMENT '作业ID',
  `course_id` int NOT NULL COMMENT '课程ID',
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '作业标题',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '作业描述',
  `deadline` datetime NOT NULL COMMENT '截止时间',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：0-已关闭 1-进行中',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='作业表';

CREATE TABLE `menus` (
  `id` int NOT NULL,
  `role_type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '菜单分组：1-学生端 2-管理端',
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '菜单名称',
  `icon` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '图标',
  `url` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '链接地址',
  `sort_order` int NOT NULL DEFAULT '0' COMMENT '排序',
  `is_visible` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否显示：0-隐藏 1-显示',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='底部菜单表';

CREATE TABLE `messages` (
  `id` int NOT NULL COMMENT '消息ID',
  `sender_id` int DEFAULT NULL COMMENT '发送者ID（系统消息为NULL）',
  `receiver_id` int NOT NULL COMMENT '接收者ID',
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '消息标题',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '消息内容',
  `msg_type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '消息类型：1-上课提醒 2-作业通知 3-系统通知',
  `is_read` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否已读：0-未读 1-已读',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  `extra_data` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '额外数据(JSON格式)',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='消息表';

CREATE TABLE `mp_subscribe_log` (
  `id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0',
  `user_id` int UNSIGNED NOT NULL DEFAULT '0',
  `template_key` varchar(32) NOT NULL DEFAULT '',
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '1成功 0失败',
  `errcode` int NOT NULL DEFAULT '0',
  `errmsg` varchar(255) NOT NULL DEFAULT '',
  `title` varchar(100) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `mp_subscriptions` (
  `id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0',
  `user_id` int UNSIGNED NOT NULL DEFAULT '0',
  `template_key` varchar(32) NOT NULL DEFAULT '',
  `quota` int NOT NULL DEFAULT '0' COMMENT '剩余可发送次数',
  `total_authorized` int NOT NULL DEFAULT '0',
  `total_sent` int NOT NULL DEFAULT '0',
  `last_send_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `news` (
  `id` int NOT NULL,
  `title` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '新闻标题',
  `summary` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '摘要',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '内容',
  `cover_image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '封面图片',
  `author` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '作者',
  `view_count` int NOT NULL DEFAULT '0' COMMENT '浏览次数',
  `is_top` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否置顶',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '状态',
  `published_at` datetime DEFAULT NULL COMMENT '发布时间',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `like_count` int NOT NULL DEFAULT '0' COMMENT '点赞数',
  `flower_count` int NOT NULL DEFAULT '0' COMMENT '鲜花数',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='新闻表';

CREATE TABLE `news_comment_reactions` (
  `id` int NOT NULL,
  `comment_id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `visitor_key` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reaction_type` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'like/flower',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='新闻评论互动表';

CREATE TABLE `news_comments` (
  `id` int NOT NULL,
  `news_id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `nickname` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `like_count` int NOT NULL DEFAULT '0',
  `flower_count` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='新闻评论表';

CREATE TABLE `news_reactions` (
  `id` int NOT NULL,
  `news_id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `visitor_key` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reaction_type` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'like/flower',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='新闻点赞送花记录表';

CREATE TABLE `notice_reads` (
  `id` int NOT NULL,
  `notice_id` int NOT NULL COMMENT '通知ID',
  `student_id` int NOT NULL COMMENT '学生ID',
  `read_at` datetime DEFAULT CURRENT_TIMESTAMP COMMENT '阅读时间',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='通知阅读记录表';

CREATE TABLE `notification_read_logs` (
  `id` int NOT NULL,
  `notification_id` int NOT NULL COMMENT '消息ID',
  `member_id` int NOT NULL COMMENT '会员ID',
  `read_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '阅读时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id` int NOT NULL,
  `member_id` int NOT NULL COMMENT '接收消息的会员ID',
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '消息标题',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '消息内容',
  `type` tinyint NOT NULL DEFAULT '1' COMMENT '消息类型: 1.系统通知, 2.订单通知, 3.交易通知, 4.活动通知',
  `is_read` tinyint NOT NULL DEFAULT '0' COMMENT '是否已读: 0.未读, 1.已读',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_items` (
  `id` int NOT NULL,
  `order_id` int NOT NULL COMMENT '订单ID',
  `product_id` int NOT NULL COMMENT '产品ID',
  `quantity` int NOT NULL COMMENT '购买数量',
  `unit_price` decimal(10,2) NOT NULL COMMENT '单价',
  `total_price` decimal(10,2) NOT NULL COMMENT '总价',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_logs` (
  `id` int NOT NULL,
  `order_id` int NOT NULL COMMENT '订单ID',
  `operator_id` int NOT NULL COMMENT '操作人ID',
  `operator_type` int NOT NULL COMMENT '操作人类型',
  `action` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '操作类型',
  `remark` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '备注',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
  `id` int UNSIGNED NOT NULL,
  `order_no` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `platform_user_id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL,
  `plan_id` int UNSIGNED NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `period` enum('monthly','yearly') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'monthly',
  `pay_method` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pay_status` tinyint NOT NULL DEFAULT '0' COMMENT '0待付1已付2退款',
  `trade_no` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='订阅订单';

CREATE TABLE `page_contents` (
  `id` int NOT NULL,
  `page_key` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '页面标识（about/pricing/contact）',
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '页面标题',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '页面内容',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='单页内容表';

CREATE TABLE `plan_features` (
  `plan_id` int UNSIGNED NOT NULL,
  `feature_id` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='套餐包含功能';

CREATE TABLE `plans` (
  `id` int UNSIGNED NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price_monthly` decimal(10,2) NOT NULL DEFAULT '0.00',
  `price_yearly` decimal(10,2) NOT NULL DEFAULT '0.00',
  `max_students` int NOT NULL DEFAULT '50',
  `max_teachers` int NOT NULL DEFAULT '5',
  `allow_branches` tinyint NOT NULL DEFAULT '0' COMMENT '是否允许开设分校',
  `max_branches` int NOT NULL DEFAULT '0' COMMENT '分校数量上限（不含总校）',
  `max_storage_mb` int NOT NULL DEFAULT '5120',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `sort_order` int NOT NULL DEFAULT '0',
  `status` tinyint NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='套餐版本';

CREATE TABLE `platform_admins` (
  `id` int UNSIGNED NOT NULL,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `real_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='平台超管';

CREATE TABLE `platform_notices` (
  `id` int UNSIGNED NOT NULL,
  `title` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_type` enum('all','tenant','plan') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `target_id` int UNSIGNED DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '1',
  `published_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='平台公告';

CREATE TABLE `platform_poster_presets` (
  `id` int NOT NULL,
  `slot_key` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '预设标识',
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '名称',
  `image_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '图片路径或七牛URL',
  `sort_order` int NOT NULL DEFAULT '0',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1显示 0隐藏',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='平台海报背景预设';

CREATE TABLE `platform_settings` (
  `setting_key` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='平台全局配置';

CREATE TABLE `platform_users` (
  `id` int UNSIGNED NOT NULL,
  `phone` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `real_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='平台注册用户';

CREATE TABLE `point_products` (
  `id` int NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '商品名称',
  `image_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '商品图片',
  `points` int NOT NULL DEFAULT '0' COMMENT '所需积分',
  `stock` int NOT NULL DEFAULT '0' COMMENT '库存数量',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：1上架 0下架',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='积分商品表';

CREATE TABLE `promoter_commission_settings` (
  `id` int NOT NULL,
  `promoter_id` int NOT NULL COMMENT '推广人ID',
  `commission_type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '佣金类型：1固定金额 2按比例 3课时奖励',
  `commission_value` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '佣金值',
  `commission_lessons` int NOT NULL DEFAULT '0' COMMENT '课时奖励数',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推广人佣金设置表';

CREATE TABLE `promoter_commissions` (
  `id` int NOT NULL,
  `promoter_id` int NOT NULL COMMENT '推广人ID',
  `referral_id` int NOT NULL COMMENT '推广记录ID',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '佣金金额',
  `lessons` int NOT NULL DEFAULT '0' COMMENT '课时数',
  `type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '类型: 1金额 2课时',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '状态：0待发放 1已发放',
  `settled_at` datetime DEFAULT NULL COMMENT '发放时间',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推广佣金记录表';

CREATE TABLE `promoter_referrals` (
  `id` int NOT NULL,
  `promoter_id` int NOT NULL COMMENT '推广人ID',
  `user_id` int NOT NULL COMMENT '注册用户ID',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态: 1已注册 2已缴费',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '充值金额',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推广记录表';

CREATE TABLE `promoters` (
  `id` int NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '推广人姓名',
  `phone` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '手机号',
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '用户名',
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '密码',
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '推广码',
  `commission_type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '佣金类型: 1固定金额 2按比例 3课时',
  `commission_value` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '佣金值',
  `commission_lessons` int NOT NULL DEFAULT '0' COMMENT '课时奖励数',
  `total_referrals` int NOT NULL DEFAULT '0' COMMENT '总推荐人数',
  `paid_referrals` int NOT NULL DEFAULT '0' COMMENT '已缴费人数',
  `total_commission` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '累计佣金',
  `total_lessons` int NOT NULL DEFAULT '0' COMMENT '累计课时',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态: 1启用 0禁用',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推广人表';

CREATE TABLE `public_videos` (
  `id` int NOT NULL,
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '视频标题',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '视频描述',
  `cover_image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '封面图片',
  `video_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '视频路径',
  `duration` int NOT NULL DEFAULT '0' COMMENT '视频时长',
  `view_count` int NOT NULL DEFAULT '0' COMMENT '浏览次数',
  `sort_order` int NOT NULL DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='公开视频课程表';

CREATE TABLE `recharge_records` (
  `id` int NOT NULL,
  `user_id` int NOT NULL COMMENT '用户ID',
  `amount` decimal(10,2) NOT NULL COMMENT '充值金额',
  `payment_method` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '支付方式',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '充值状态：0=待处理，1=成功，2=失败',
  `create_time` datetime NOT NULL COMMENT '创建时间',
  `update_time` datetime NOT NULL COMMENT '更新时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='充值记录表';

CREATE TABLE `referral_poster_backgrounds` (
  `id` int NOT NULL,
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '背景名称',
  `image_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '图片路径',
  `sort_order` int NOT NULL DEFAULT '0',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1显示 0隐藏',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推荐海报背景图';

CREATE TABLE `referral_rewards` (
  `id` int NOT NULL,
  `referrer_id` int NOT NULL,
  `referee_id` int NOT NULL,
  `order_id` int NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `referrals` (
  `id` int NOT NULL,
  `referrer_id` int NOT NULL COMMENT '推荐人ID',
  `promoter_id` int DEFAULT NULL COMMENT '推广人ID',
  `referrer_type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '推荐人类型：1学生 2推广人',
  `referrer_role` tinyint(1) NOT NULL COMMENT '推荐人角色',
  `referee_id` int NOT NULL COMMENT '被推荐人ID',
  `referral_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '推荐码',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态',
  `amount` decimal(10,2) DEFAULT '0.00' COMMENT '充值金额',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推荐关系表';

CREATE TABLE `renewal_packages` (
  `id` int NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '续费包名称',
  `course_id` int NOT NULL COMMENT '关联课程ID',
  `lessons` int NOT NULL COMMENT '课时数',
  `price` decimal(10,2) NOT NULL COMMENT '价格',
  `status` tinyint(1) DEFAULT '1' COMMENT '状态 1启用 0禁用',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='续费包表';

CREATE TABLE `sms_logs` (
  `id` int UNSIGNED NOT NULL,
  `phone` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `template_code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '0',
  `provider_response` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='短信发送日志';

CREATE TABLE `student_courses` (
  `id` int NOT NULL,
  `student_id` int NOT NULL COMMENT '学生ID',
  `course_id` int NOT NULL COMMENT '课程ID',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `class_time` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '上课时间(JSON格式)',
  `valid_from` date DEFAULT NULL COMMENT '生效日期',
  `valid_until` date DEFAULT NULL COMMENT '失效日期',
  `teacher_id` int DEFAULT NULL COMMENT '授课老师ID',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='学生课程关联表';

CREATE TABLE `student_points` (
  `id` int NOT NULL,
  `student_id` int NOT NULL COMMENT '学生ID',
  `points` int NOT NULL COMMENT '积分',
  `type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '类型：homework-作业 checkin-打卡 course-上课',
  `reference_id` int DEFAULT NULL COMMENT '关联ID',
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '描述',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `exchange_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '兑换状态：0待核销 1已核销 2已退回',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='学生积分表';

CREATE TABLE `system_settings` (
  `id` int NOT NULL,
  `setting_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tenant_campuses` (
  `id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '校区名称',
  `code` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '机构内唯一标识',
  `is_head` tinyint NOT NULL DEFAULT '0' COMMENT '1=总校',
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1正常 0停用',
  `sort_order` int NOT NULL DEFAULT '0',
  `class_time_max_students` int NOT NULL DEFAULT '50' COMMENT '上课时段默认容纳人数，0为不限',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='租户校区';

CREATE TABLE `categories` (
  `id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL COMMENT '租户',
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '类别名称',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1启用 0停用',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='学科类别字典';

CREATE TABLE `tenant_group_features` (
  `group_id` int UNSIGNED NOT NULL,
  `feature_id` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户组功能权限';

CREATE TABLE `tenant_members` (
  `id` int UNSIGNED NOT NULL,
  `platform_user_id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL,
  `role` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'owner' COMMENT 'owner/admin',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='平台用户与租户关系';

CREATE TABLE `tenant_role_groups` (
  `id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `base_role` tinyint DEFAULT NULL COMMENT '1学生2老师3教务 NULL自定义',
  `is_default` tinyint NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='租户内用户组';

CREATE TABLE `tenant_user_groups` (
  `user_id` int UNSIGNED NOT NULL,
  `group_id` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='租户用户所属组';

CREATE TABLE `tenants` (
  `id` int UNSIGNED NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '机构名称',
  `slug` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '子域名标识',
  `custom_domain` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `owner_platform_user_id` int UNSIGNED DEFAULT NULL,
  `plan_id` int UNSIGNED DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1正常 0停用 2试用',
  `trial_ends_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `max_students` int NOT NULL DEFAULT '50',
  `max_teachers` int NOT NULL DEFAULT '5',
  `allow_branches` tinyint NOT NULL DEFAULT '0' COMMENT '是否允许开设分校',
  `max_branches` int NOT NULL DEFAULT '0' COMMENT '分校数量上限（不含总校）',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='租户机构';

CREATE TABLE `transactions` (
  `id` int NOT NULL,
  `transaction_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_id` int NOT NULL,
  `type` tinyint NOT NULL COMMENT '1:充值, 2:消费, 3:提现, 4:转账, 5:推荐奖励',
  `amount` decimal(10,2) NOT NULL,
  `balance` decimal(10,2) NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `upload_settings` (
  `id` int NOT NULL,
  `storage_type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local' COMMENT '存储类型',
  `qiniu_access_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qiniu_secret_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qiniu_bucket` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qiniu_domain` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qiniu_region` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'z0' COMMENT '七牛存储区域',
  `tencent_secret_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tencent_secret_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tencent_bucket` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tencent_region` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tencent_domain` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='上传设置表';

CREATE TABLE `user_campus_scopes` (
  `user_id` int UNSIGNED NOT NULL,
  `campus_id` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户可管理的校区';

CREATE TABLE `users` (
  `id` int NOT NULL COMMENT '用户ID',
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '用户名',
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '密码（MD5加密）',
  `real_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '真实姓名',
  `phone` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '手机号',
  `email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '邮箱',
  `role` tinyint(1) NOT NULL DEFAULT '1' COMMENT '角色：1-学生 2-老师 3-教务',
  `avatar` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '头像路径',
  `class_time` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '上课时间（JSON格式）',
  `total_lessons` int NOT NULL DEFAULT '0' COMMENT '总节课数',
  `used_lessons` int NOT NULL DEFAULT '0' COMMENT '已上课节数',
  `balance` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '账户余额',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：0-禁用 1-启用',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  `referral_code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referred_by` int DEFAULT NULL,
  `promoter_id` int DEFAULT NULL COMMENT '推广人ID',
  `commission_balance` decimal(10,2) NOT NULL DEFAULT '0.00',
  `deleted_at` datetime DEFAULT NULL,
  `teacher_id` int DEFAULT NULL COMMENT '授课老师ID',
  `new_viewed` tinyint(1) DEFAULT '0' COMMENT '新生标记是否已查看',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '校区ID',
  `mp_openid` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '小程序 OpenID',
  `category_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '老师任教类别，0=未分类'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户表';

CREATE TABLE `video_progress` (
  `id` int NOT NULL COMMENT '学习进度ID',
  `video_id` int NOT NULL COMMENT '视频ID',
  `student_id` int NOT NULL COMMENT '学生ID',
  `progress` int NOT NULL DEFAULT '0' COMMENT '观看进度（秒）',
  `is_completed` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否完成：0-未完成 1-已完成',
  `last_watch_time` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '最后观看时间',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='视频学习进度表';

CREATE TABLE `videos` (
  `id` int NOT NULL COMMENT '视频ID',
  `course_id` int NOT NULL COMMENT '课程ID',
  `title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '视频标题',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '视频描述',
  `file_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '视频文件路径',
  `duration` int NOT NULL DEFAULT '0' COMMENT '视频时长（秒）',
  `cover_image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '封面图片',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：0-禁用 1-启用',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '租户ID'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='视频表';

CREATE TABLE `wx_bind_requests` (
  `id` int UNSIGNED NOT NULL,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0',
  `openid` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `wx_user_id` int UNSIGNED NOT NULL COMMENT '微信自动创建的临时学生',
  `target_student_id` int UNSIGNED DEFAULT NULL COMMENT '申请绑定的目标学生',
  `real_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` tinyint NOT NULL DEFAULT '0' COMMENT '0待审 1已通过 2已拒绝',
  `admin_note` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reviewed_by` int UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='微信绑定学生申请';

-- 主键、索引与自增（不继承旧库的 AUTO_INCREMENT 计数）

ALTER TABLE `banners`
  ADD PRIMARY KEY (`id`),
  ADD KEY `status_sort` (`status`,`sort_order`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `banners`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `booking_form_fields`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `field_name` (`field_name`, `campus_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `booking_form_fields`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `booking_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `booking_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `checkin_records`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `task_student_date` (`task_id`,`student_id`,`checkin_date`),
  ADD KEY `task_id` (`task_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `checkin_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `checkin_tasks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `creator_id` (`creator_id`),
  ADD KEY `status_enddate` (`status`,`end_date`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `checkin_tasks`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

-- P11d：人工核销（manual checkin）三表；旧站由 modules/manual_checkin.php 运行时建表，迁移到静态 schema
CREATE TABLE `mc_tasks` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0',
  `campus_id` int UNSIGNED NOT NULL DEFAULT '0',
  `name` varchar(100) NOT NULL DEFAULT '',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `rest_dates` text DEFAULT NULL,
  `day_score` decimal(5,1) NOT NULL DEFAULT '1.0',
  `remark` varchar(500) NOT NULL DEFAULT '',
  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1进行中 2已结束',
  `created_by` int UNSIGNED NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ended_at` datetime DEFAULT NULL,
  `notify_student` tinyint NOT NULL DEFAULT '1' COMMENT '记分后是否发消息提醒学生 1开 0关',
  PRIMARY KEY (`id`),
  KEY `idx_tenant` (`tenant_id`),
  KEY `idx_status` (`tenant_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='人工核销任务表';

CREATE TABLE `mc_members` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0',
  `task_id` int UNSIGNED NOT NULL,
  `student_id` int UNSIGNED NOT NULL DEFAULT '0',
  `name` varchar(50) NOT NULL DEFAULT '',
  `sort` tinyint NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_task_student` (`task_id`,`student_id`),
  KEY `idx_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='人工核销成员表';

CREATE TABLE `mc_records` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` int UNSIGNED NOT NULL DEFAULT '0',
  `task_id` int UNSIGNED NOT NULL,
  `member_id` int UNSIGNED NOT NULL,
  `record_date` date NOT NULL,
  `score` decimal(5,1) NOT NULL DEFAULT '1.0',
  `is_makeup` tinyint NOT NULL DEFAULT '0' COMMENT '1=补卡（事后补记过去日期）',
  `remark` varchar(255) NOT NULL DEFAULT '',
  `created_by` int UNSIGNED NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_member_date` (`member_id`,`record_date`),
  KEY `idx_task` (`task_id`),
  KEY `idx_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='人工核销记录表';

ALTER TABLE `class_notices`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `class_notices`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `class_times`
  ADD PRIMARY KEY (`id`),
  ADD KEY `day_of_week` (`day_of_week`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `class_times`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `commission_settings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `commission_settings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `commission_withdrawals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_status` (`tenant_id`,`status`),
  ADD KEY `idx_user` (`user_id`);

ALTER TABLE `commission_withdrawals`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `commissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `referrer_id` (`referrer_id`),
  ADD KEY `referral_id` (`referral_id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `commissions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `consumption_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

ALTER TABLE `consumption_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;


ALTER TABLE `copybook_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `tenant_slug` (`tenant_id`,`slug`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `copybook_categories`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `copybook_char_library`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category_id` (`category_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `copybook_char_library`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `copybooks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `copybooks`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `course_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `student_record_type` (`student_id`,`record_type`),
  ADD KEY `created_at` (`created_at`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `course_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT COMMENT '销课记录ID';

ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `courses`
  MODIFY `id` int NOT NULL AUTO_INCREMENT COMMENT '课程ID';

ALTER TABLE `features`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_code` (`code`);

ALTER TABLE `features`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `homework_reviews`
  ADD PRIMARY KEY (`id`),
  ADD KEY `submission_id` (`submission_id`),
  ADD KEY `reviewer_id` (`reviewer_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `homework_reviews`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `homework_submissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `homework_submissions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `homeworks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `homeworks`
  MODIFY `id` int NOT NULL AUTO_INCREMENT COMMENT '作业ID';

ALTER TABLE `menus`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `menus`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `receiver_id` (`receiver_id`),
  ADD KEY `receiver_read` (`receiver_id`,`is_read`),
  ADD KEY `receiver_type` (`receiver_id`,`msg_type`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `messages`
  MODIFY `id` int NOT NULL AUTO_INCREMENT COMMENT '消息ID';

ALTER TABLE `mp_subscribe_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_time` (`tenant_id`,`created_at`),
  ADD KEY `idx_tenant_user` (`tenant_id`,`user_id`);

ALTER TABLE `mp_subscribe_log`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `mp_subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_tenant_user_tpl` (`tenant_id`,`user_id`,`template_key`);

ALTER TABLE `mp_subscriptions`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `news`
  ADD PRIMARY KEY (`id`),
  ADD KEY `status_top_published` (`status`,`is_top`,`published_at`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `news`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `news_comment_reactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_reaction` (`comment_id`,`user_id`,`reaction_type`),
  ADD UNIQUE KEY `uniq_visitor_reaction` (`comment_id`,`visitor_key`,`reaction_type`),
  ADD KEY `comment_id` (`comment_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `news_comment_reactions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `news_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `news_id` (`news_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `news_comments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `news_reactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_news_user_reaction` (`news_id`,`user_id`,`reaction_type`),
  ADD UNIQUE KEY `uniq_news_visitor_reaction` (`news_id`,`visitor_key`,`reaction_type`),
  ADD KEY `news_id` (`news_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `news_reactions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `notice_reads`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `notice_student` (`notice_id`,`student_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `notice_reads`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `notification_read_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT,
  ADD PRIMARY KEY (`id`);

ALTER TABLE `notifications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT,
  ADD PRIMARY KEY (`id`);

ALTER TABLE `order_items`
  MODIFY `id` int NOT NULL AUTO_INCREMENT,
  ADD PRIMARY KEY (`id`);

ALTER TABLE `order_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT,
  ADD PRIMARY KEY (`id`);

ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_order_no` (`order_no`),
  ADD KEY `idx_tenant` (`tenant_id`);

ALTER TABLE `orders`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `page_contents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_tenant_page_key` (`tenant_id`,`page_key`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `page_contents`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `plan_features`
  ADD PRIMARY KEY (`plan_id`,`feature_id`);

ALTER TABLE `plans`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_code` (`code`);

ALTER TABLE `plans`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `platform_admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_username` (`username`);

ALTER TABLE `platform_admins`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `platform_notices`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `platform_notices`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `platform_poster_presets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_slot` (`slot_key`);

ALTER TABLE `platform_poster_presets`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `platform_settings`
  ADD PRIMARY KEY (`setting_key`);

ALTER TABLE `platform_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_phone` (`phone`),
  ADD UNIQUE KEY `uk_email` (`email`);

ALTER TABLE `platform_users`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `point_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `point_products`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `promoter_commission_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `promoter_id` (`promoter_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `promoter_commission_settings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `promoter_commissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `promoter_id` (`promoter_id`),
  ADD KEY `referral_id` (`referral_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `promoter_commissions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `promoter_referrals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD KEY `promoter_id` (`promoter_id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `promoter_referrals`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `promoters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `phone` (`phone`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `promoters`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `public_videos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `status_sort` (`status`,`sort_order`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `public_videos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `recharge_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

ALTER TABLE `recharge_records`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;


ALTER TABLE `referral_poster_backgrounds`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `referral_poster_backgrounds`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `referral_rewards`
  MODIFY `id` int NOT NULL AUTO_INCREMENT,
  ADD PRIMARY KEY (`id`);

ALTER TABLE `referrals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `referrer_id` (`referrer_id`),
  ADD KEY `referee_id` (`referee_id`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `referrals`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `renewal_packages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_course_id` (`course_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `renewal_packages`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `sms_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_phone` (`phone`);

ALTER TABLE `sms_logs`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `student_courses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_course` (`student_id`,`course_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `student_courses`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `student_points`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `type` (`type`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `student_points`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `system_settings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `tenant_campuses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_tenant_code` (`tenant_id`,`code`),
  ADD KEY `idx_tenant` (`tenant_id`);

ALTER TABLE `tenant_campuses`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_tenant_name` (`tenant_id`,`name`),
  ADD KEY `idx_tenant` (`tenant_id`);

ALTER TABLE `categories`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `tenant_group_features`
  ADD PRIMARY KEY (`group_id`,`feature_id`);

ALTER TABLE `tenant_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_user_tenant` (`platform_user_id`,`tenant_id`);

ALTER TABLE `tenant_members`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `tenant_role_groups`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant` (`tenant_id`);

ALTER TABLE `tenant_role_groups`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `tenant_user_groups`
  ADD PRIMARY KEY (`user_id`,`group_id`);

ALTER TABLE `tenants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_slug` (`slug`),
  ADD UNIQUE KEY `uk_custom_domain` (`custom_domain`);

ALTER TABLE `tenants`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `transactions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT,
  ADD PRIMARY KEY (`id`);

ALTER TABLE `upload_settings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `upload_settings`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `user_campus_scopes`
  ADD PRIMARY KEY (`user_id`,`campus_id`),
  ADD KEY `idx_campus` (`campus_id`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_tenant_username` (`tenant_id`,`username`),
  ADD UNIQUE KEY `uk_tenant_phone` (`tenant_id`,`phone`),
  ADD UNIQUE KEY `uk_tenant_mp_openid` (`tenant_id`,`mp_openid`),
  ADD KEY `role_status` (`role`,`status`),
  ADD KEY `idx_teacher_id` (`teacher_id`),
  ADD KEY `idx_referral_code` (`referral_code`),
  ADD KEY `deleted_at` (`deleted_at`),
  ADD KEY `idx_tenant_id` (`tenant_id`),
  ADD KEY `idx_campus_id` (`campus_id`);

ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT COMMENT '用户ID';

ALTER TABLE `video_progress`
  ADD PRIMARY KEY (`id`),
  ADD KEY `video_id` (`video_id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `video_progress`
  MODIFY `id` int NOT NULL AUTO_INCREMENT COMMENT '学习进度ID';

ALTER TABLE `videos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `idx_tenant_id` (`tenant_id`);

ALTER TABLE `videos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT COMMENT '视频ID';

ALTER TABLE `wx_bind_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_status` (`tenant_id`,`status`),
  ADD KEY `idx_openid` (`openid`),
  ADD KEY `idx_wx_user` (`wx_user_id`);

ALTER TABLE `wx_bind_requests`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

-- 外键约束（必须最后建：被引用列需先有索引）

ALTER TABLE `consumption_records`
  ADD CONSTRAINT `consumption_records_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `recharge_records`
  ADD CONSTRAINT `recharge_records_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
