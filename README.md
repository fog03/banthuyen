# Naval Front · Bản chơi thử trên Render

Bản này giữ luật 1v1 và 1v1v1 của Naval Front. Tệp `render.yaml` khai báo một Web Service Docker và một cơ sở dữ liệu Render Postgres, cả hai dùng gói Free tại Singapore. Nginx nhận web và WebSocket trên cùng cổng. Laravel xử lý API, Reverb gửi sự kiện và tiến trình đồng hồ quản lý thời hạn. Render cấp đường dẫn HTTPS. Cấu hình này dùng cache tệp trên một máy chủ tạm, không cần tạo Redis riêng.

Trong cả phòng hai và ba người, **bắn trúng được bắn tiếp**. Sau mỗi lần trúng, kể cả đánh chìm tàu, đồng hồ trở về 30 giây nếu trận đấu chưa kết thúc. Bắn trượt, bị chặn hoàn toàn hoặc hết giờ thì chuyển lượt.

Nếu bạn đã triển khai bản trước, chỉ cần cập nhật hai thư mục `app` và `resources` trong kho GitHub, sau đó triển khai bản cập nhật trên dịch vụ Render hiện có. Bản sửa luật bắn không yêu cầu tạo lại cơ sở dữ liệu.

## Đưa game lên mạng

1. Mở [GitHub](https://github.com/new), tạo kho mới, ví dụ `naval-front-render`. Chọn **Private** để giữ kín mã nguồn. Để trống các lựa chọn tạo README, giấy phép và .gitignore.
2. Trong kho mới chọn **uploading an existing file**. Nếu kho đã có tệp, chọn **Add file → Upload files**. Kéo tất cả tệp và thư mục bên trong bản Render đã giải nén lên trang. Chọn **Commit changes**. Xem [hướng dẫn tải lên của GitHub](https://docs.github.com/en/repositories/working-with-files/managing-files/adding-a-file-to-a-repository).
3. Kiểm tra trang chính của kho hiển thị trực tiếp `render.yaml`, `Dockerfile`, `start.sh`, `nginx.conf.template`, `artisan`, `app`, `resources` và các tệp còn lại. Đừng tải lên tệp ZIP, thư mục cha, thư mục game Windows hay tệp .env của máy bạn.
4. Đăng nhập [Render Dashboard](https://dashboard.render.com/). Chọn **New → Blueprint**, kết nối GitHub, cấp quyền cho đúng kho vừa tạo rồi nhấn **Connect**. Nhập tên Blueprint, chọn nhánh bạn vừa tải lên, thường là `main`, giữ đường dẫn `render.yaml`. Xem [các bước tạo Blueprint](https://render.com/docs/infrastructure-as-code).
5. Kiểm tra dịch vụ `naval-front-play` và cơ sở dữ liệu `naval-front-matches` đều hiện **Free**, chi phí dự kiến cho hai tài nguyên là **$0**. Nếu xuất hiện gói trả phí, dừng trước khi xác nhận và kiểm tra hạn mức. Chọn **Deploy Blueprint**. Render tự cấp hai bí mật và URL kết nối nội bộ Postgres. Không cần nhập khóa, lệnh khởi chạy hay tên miền riêng.
6. Khi Web Service chuyển sang **Live**, mở đường dẫn HTTPS có đuôi `.onrender.com` ở đầu trang dịch vụ. Chọn **Tạo phòng → Riêng tư** và số người. Dùng **Sao chép lời mời** gửi cho bạn bè. Sau khi mỗi người bố trí tàu và chọn **Sẵn sàng**, chủ phòng bấm **Bắt đầu trận đấu**. Khi đã triển khai thành công, bạn có thể tắt máy chủ trên máy tính cá nhân.

## Kiểm tra kết nối

- Mở `/up` trên tên miền của game để kiểm tra Laravel. Mở `/api/signal` để kiểm tra cổng WebSocket công khai bằng 443. Thử gửi chat giữa hai thiết bị và xác nhận tin nhắn xuất hiện ở cả hai.
- Nếu Render báo thiếu Blueprint hoặc Dockerfile, kiểm tra các tệp nằm ngay ở gốc kho và nhánh đã chọn là nhánh chứa mã.
- Nếu có lỗi thiếu biến môi trường, kiểm tra bạn đã chọn **Blueprint**. Tệp này tự liên kết cơ sở dữ liệu. Web Service tạo thủ công sẽ thiếu liên kết và khóa.
- Khi game báo đang kết nối liên tục, mở đúng URL HTTPS do Render hiển thị. Dịch vụ chỉ chấp nhận WebSocket từ hostname của Render. Xem [WebSockets trên Render](https://render.com/docs/websocket).
- Nếu triển khai lỗi, mở **Logs** của Web Service và tìm lỗi đầu tiên sau lệnh thất bại. Giữ kín các khóa và URL cơ sở dữ liệu. Tránh cập nhật mã khi có trận đang chơi vì thay máy chủ có thể ngắt kết nối.

## Giới hạn khi chơi thử

Theo [điều kiện gói miễn phí của Render](https://render.com/docs/free), mỗi workspace chỉ có một Postgres Free hoạt động. Dữ liệu nằm trên Postgres nên vẫn còn khi Web Service ngủ. Postgres Free hết hạn sau **30 ngày kể từ lúc tạo** và không có bản sao lưu được quản lý. Không dùng tài khoản hoặc mật khẩu quan trọng. Bản Render bắt đầu với dữ liệu mới, độc lập với máy chủ Windows.

Web Service Free có thể ngủ sau **15 phút** không có lưu lượng đến. Lần truy cập sau có thể mất khoảng một phút để khởi động. Mở game trước khi gửi lời mời. Theo dõi hạn mức miễn phí của workspace. Khi kết thúc đợt thử, nếu đã lưu dữ liệu cần thiết, kiểm tra và xóa đúng hai tài nguyên thử trong Dashboard nếu không còn sử dụng. Không xóa cơ sở dữ liệu khác để lấy chỗ.

Tệp cấu hình đã được kiểm tra theo lược đồ Blueprint. Cần xem kết quả build, nhật ký và URL trên tài khoản Render của bạn để xác nhận bản triển khai thật.
